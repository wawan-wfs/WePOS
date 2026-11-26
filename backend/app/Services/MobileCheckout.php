<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shift;
use App\Models\Store;
use App\Models\Table;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Cash-only pilot. A receipt and every financial/stock side effect share one
 * database transaction. Never expire keys or interpret a timeout as failure.
 */
class MobileCheckout
{
    public function __construct(private readonly OrderService $orders)
    {
    }

    public function quote(User $user, array $data): array
    {
        $shift = $this->shift($user, $data['shift_id'], false);
        $store = $user->store;
        $priced = $this->price($user, $store, $data, false);

        return $this->totals($priced) + ['shift_id' => $shift->id] + (isset($data['warehouse_id'])?['warehouse_id'=>(int)$data['warehouse_id']]:[]);
    }

    public function checkout(User $user, array $data): array
    {
        // Build deterministic data from validated values, not raw JSON key order.
        try {
            $data = (int) ($data['contract_version'] ?? 1) === 2
                ? ExpandedCheckoutIntent::normalize($data)
                : $this->normalize($data);
        } catch (\InvalidArgumentException $e) {
            throw new OrderException('Data checkout tidak valid.');
        }
        $key = $data['request_key'];
        $scope = ['store_id' => $user->store_id, 'user_id' => $user->id, 'request_key' => $key];
        $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($user, $data, $scope, $hash, $key) {
            // The unique claim is the first write; it serializes duplicate requests.
            // On any exception the claim and all side effects roll back together.
            $claimed = DB::table('mobile_checkout_receipts')->insertOrIgnore($scope + [
                'payload_hash' => $hash, 'created_at' => now(),
            ]);
            $entry = DB::table('mobile_checkout_receipts')->where($scope)->lockForUpdate()->first();

            if ($entry && $entry->receipt !== null &&
                CheckoutResolution::isAbandoned(json_decode($entry->receipt, true, 512, JSON_THROW_ON_ERROR))) {
                throw new OrderException('Kunci transaksi sudah ditutup tanpa penjualan.', 409);
            }
            if (!$entry || !hash_equals($entry->payload_hash, $hash)) {
                throw new OrderException('Kunci transaksi sudah digunakan untuk data berbeda.', 409);
            }
            if (!$claimed) {
                if ($entry->receipt === null) {
                    throw new OrderException('Transaksi belum dapat dikonfirmasi. Gunakan kunci yang sama.', 409);
                }
                return ['receipt' => json_decode($entry->receipt, true, 512, JSON_THROW_ON_ERROR), 'replayed' => true];
            }

            $currentUser = User::whereKey($user->id)->lockForUpdate()->first();
            if (!$currentUser?->is_active || (int) $currentUser->store_id !== (int) $user->store_id ||
                !$currentUser->checkPermissionTo('access_pos', 'web') || !$currentUser->checkPermissionTo('create_order', 'web')) {
                throw new OrderException('Akun atau izin sudah berubah.', 403);
            }
            $user = $currentUser;
            $shift = $this->shift($user, $data['shift_id'], true);
            $store = Store::whereKey($user->store_id)->lockForUpdate()->firstOrFail();
            $user->setRelation('store', $store);
            if (!$store->is_active) {
                throw new OrderException('Toko tidak aktif.', 403);
            }
            $priced = $this->price($user, $store, $data, true);
            if ((int) $priced['total'] !== $data['expected_total']) {
                throw new OrderException('Total berubah. Periksa harga terbaru sebelum membayar.', 409);
            }
            if ($data['cash_tendered'] < $data['expected_total'] || $data['expected_total'] <= 0) {
                throw new OrderException('Pembayaran tunai tidak mencukupi atau total tidak valid.');
            }

            // Do not pass the legacy globally unique web idempotency key.
            $order = $this->orders->create($user, $shift, [
                'items' => $data['items'],
                'warehouse_id' => $data['warehouse_id']??null,
                'order_type' => $data['order_type'] ?? 'takeaway',
                'table_number' => $data['table_number'] ?? null,
                'discount_id' => $data['discount_id'] ?? null,
                'notes' => $data['notes'] ?? null,
                'customer_id' => $data['customer_id'],
                'discount_amount' => $data['discount_amount'],
            ], lockPricing: true);
            if ((int) $order->total !== $data['expected_total']) {
                throw new OrderException('Total berubah. Periksa kembali keranjang.', 409);
            }
            $order = $this->orders->pay($order, $user, [
                ['payment_method' => 'cash', 'amount' => $data['cash_tendered']],
            ]);

            // Store a minimal immutable acknowledgement, not a mutable order or PII.
            $receipt = [
                'request_key' => $key,
                'store_id' => (int) $user->store_id,
                'user_id' => (int) $user->id,
                'shift_id' => (int) $shift->id,
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'payment_status' => $order->payment_status,
                'total' => (int) $order->total,
                'cash_tendered' => $data['cash_tendered'],
                'change' => (int) $order->change_amount,
            ];
            if (($data['contract_version'] ?? 1) === 2) {
                $receipt['contract_version'] = 2;
                if(isset($data['warehouse_id']))$receipt['warehouse_id']=(int)$order->warehouse_id;
            }
            DB::table('mobile_checkout_receipts')->where('id', $entry->id)->update([
                'order_id' => $order->id,
                'receipt' => json_encode($receipt, JSON_THROW_ON_ERROR),
            ]);

            return ['receipt' => $receipt, 'replayed' => false];
        }, 3);
    }

    public function receipt(User $user, string $key): array
    {
        $entry = DB::table('mobile_checkout_receipts')->where([
            'store_id' => $user->store_id, 'user_id' => $user->id, 'request_key' => strtolower($key),
        ])->first();
        if (!$entry || $entry->receipt === null) {
            throw new OrderException('Konfirmasi transaksi belum ditemukan.', 404);
        }

        $receipt = json_decode($entry->receipt, true, 512, JSON_THROW_ON_ERROR);
        $current = null;
        if (!CheckoutResolution::isAbandoned($receipt)) {
            $order = Order::withTrashed()->where('store_id', $user->store_id)
                ->where('user_id', $user->id)->find($entry->order_id);
            $current = $order && (int) $order->id === ($receipt['order_id'] ?? null)
                ? ['state' => $order->trashed() ? 'deleted' : 'found',
                    'payment_status' => $order->payment_status, 'status' => $order->status]
                : ['state' => 'missing'];
        }

        return ['receipt' => $receipt, 'replayed' => true, 'current_order' => $current];
    }

    /**
     * Atomically seal an uncertain request against future checkout.
     * If a sale won the race, return its original receipt instead.
     * No delete, no automatic refund, no release on an ambiguous HTTP error.
     */
    public function abandon(User $user, string $key): array
    {
        $key = strtolower($key);
        $scope = ['store_id' => $user->store_id, 'user_id' => $user->id, 'request_key' => $key];
        return DB::transaction(function () use ($user, $scope, $key) {
            $marker = CheckoutResolution::marker((int) $user->store_id, (int) $user->id, $key);
            $claimed = DB::table('mobile_checkout_receipts')->insertOrIgnore($scope + [
                'payload_hash' => CheckoutResolution::hash(),
                'receipt' => json_encode($marker, JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
            $entry = DB::table('mobile_checkout_receipts')->where($scope)->lockForUpdate()->first();
            if (!$entry || $entry->receipt === null) {
                throw new OrderException('Hasil belum dapat dipastikan. Jangan buat transaksi baru.', 409);
            }
            return ['receipt' => json_decode($entry->receipt, true, 512, JSON_THROW_ON_ERROR), 'replayed' => !$claimed];
        }, 3);
    }

    private function shift(User $user, int $id, bool $lock): Shift
    {
        $query = Shift::where('store_id', $user->store_id)->where('user_id', $user->id)
            ->whereKey($id)->where('status', 'open');
        if ($lock) {
            $query->lockForUpdate();
        }
        $shift = $query->first();
        if (!$shift) {
            throw new OrderException('Shift kasir tidak aktif. Gunakan shift Anda sendiri.', 409);
        }
        return $shift;
    }

    private function price(User $user, Store $store, array $data, bool $lock): array
    {
        if ($store->currency !== 'IDR') {
            throw new OrderException('Pilot checkout hanya mendukung IDR.');
        }
        $manual = (int) ($data['discount_amount'] ?? 0);
        $voucher = isset($data['discount_id']) ? (int)$data['discount_id'] : null;
        if ($voucher !== null && $manual > 0) {
            throw new OrderException('Pilih voucher atau diskon manual.');
        }
        if (($manual > 0 || $voucher !== null) && !$user->checkPermissionTo('apply_discount', 'web')) {
            throw new OrderException('Tidak memiliki izin diskon.', 403);
        }
        if (!empty($data['customer_id'])) {
            $customer = Customer::where('store_id', $store->id)->whereKey($data['customer_id'])
                ->when($lock, fn ($q) => $q->lockForUpdate())->first();
            if (!$customer) {
                throw new OrderException('Pelanggan tidak ditemukan.', 404);
            }
        }
        if ((int)($data['contract_version'] ?? 1) === 2) {
            $type = $data['order_type'];
            $table = $data['table_number'] ?? null;
            if ($type === 'dine_in') {
                $matches = Table::where('store_id',$store->id)->active()->where('name',$table)
                    ->when($lock, fn ($q)=>$q->lockForUpdate())->limit(2)->get();
                if ($matches->count() !== 1 || $matches->first()->status !== 'available') {
                    throw new OrderException('Meja tidak tersedia atau tidak unik.',409);
                }
                $occupied = Order::where('store_id',$store->id)->where('order_type','dine_in')
                    ->where('table_number',$table)->active()
                    ->when($lock,fn ($q)=>$q->lockForUpdate())->first();
                if ($occupied) {
                    throw new OrderException('Meja sudah memiliki order aktif.',409);
                }
            } elseif ($table !== null) {
                throw new OrderException('Meja hanya untuk dine-in.');
            }
            $priced = $this->orders->price($store,$data['items'],$voucher,$manual,$lock);
            // The shared stock ledger is product-level. Variant-level allocation remains a separate gate.
            foreach ($priced['lines'] as $line) {
                if ($line['product']->has_variants && !$line['variant_id']) {
                    throw new OrderException('Varian wajib dipilih untuk '.$line['product']->name.'.');
                }
            }
            $warehouse=isset($data['warehouse_id'])?(int)$data['warehouse_id']:null;
            $this->orders->validateRoute((int)$store->id,$warehouse,$lock);
            $this->orders->assertStock($priced['lines'],$lock,$warehouse);
            return $priced;
        }
        $ids = collect($data['items'])->pluck('product_id')->unique()->sort()->values();
        $query = Product::where('store_id', $store->id)->active()->whereIn('id', $ids)->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }
        $products = $query->get();
        if ($products->count() !== $ids->count()) {
            throw new OrderException('Produk tidak ditemukan atau tidak aktif.');
        }
        foreach ($products as $product) {
            if ($product->has_variants || $product->has_modifiers || $product->modifiers()->exists() || $product->variants()->exists()) {
                throw new OrderException('Produk dengan opsi tambahan belum didukung pada pilot.');
            }
        }

        $priced = $this->orders->price($store, $data['items'], null, $manual, $lock);
        $this->orders->assertStock($priced['lines'], $lock);
        return $priced;
    }

    private function totals(array $priced): array
    {
        return [
            'subtotal' => (int) $priced['subtotal'],
            'discount_amount' => (int) $priced['discount_amount'],
            'tax_amount' => (int) $priced['tax_amount'],
            'service_charge' => (int) $priced['service_charge'],
            'total' => (int) $priced['total'],
        ];
    }

    private function normalize(array $data): array
    {
        $items = array_map(fn ($line) => [
            'product_id' => (int) $line['product_id'],
            'quantity' => (int) $line['quantity'],
        ], $data['items']);
        usort($items, fn ($a, $b) => $a['product_id'] <=> $b['product_id']);

        return [
            'epoch' => $data['epoch'] ?? null,
            'request_key' => strtolower($data['request_key']),
            'shift_id' => (int) $data['shift_id'],
            'items' => $items,
            'customer_id' => isset($data['customer_id']) ? (int) $data['customer_id'] : null,
            'discount_amount' => (int) ($data['discount_amount'] ?? 0),
            'expected_total' => (int) $data['expected_total'],
            'cash_tendered' => (int) $data['cash_tendered'],
        ];
    }
}
