<?php

namespace App\Services;

use App\Models\Discount;
use App\Models\ModifierOption;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemModifier;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Refund;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * All order money/stock rules live here so POS, kitchen and future API clients agree.
 *
 *  price  → prices always come from the database (client-sent prices are ignored)
 *  total  → subtotal − discount, then service charge and tax on the discounted amount, rounded to whole rupiah
 *           (tax_inclusive: tax is extracted from the amount instead of added)
 *  stock  → checked when the order is created, deducted when it is PAID (restored on void/refund)
 */
class OrderService
{
    /**
     * Price a cart without persisting anything.
     *
     * @param  array<int, array<string, mixed>>  $items  [{product_id, variant_id?, quantity, discount_amount?, notes?, modifiers?:[{modifier_option_id}]}]
     * @return array{lines: array<int, array<string, mixed>>, subtotal: float, discount_amount: float, tax_amount: float, service_charge: float, total: float, discount: ?Discount}
     */
    public function price(Store $store, array $items, ?int $discountId = null, float $manualDiscount = 0.0, bool $lockPricing = false): array
    {
        if (empty($items)) {
            throw new OrderException('Keranjang masih kosong.');
        }

        $products = Product::where('store_id', $store->id)
            ->whereIn('id', collect($items)->pluck('product_id')->unique())
            ->with('modifiers')
            ->when($lockPricing, fn ($query) => $query->orderBy('id')->lockForUpdate())
            ->get()
            ->keyBy('id');

        $optionIds = collect($items)->flatMap(fn ($i) => collect($i['modifiers'] ?? [])->pluck('modifier_option_id'))->unique()->values();
        $options = $optionIds->isEmpty()
            ? collect()
            : ModifierOption::whereIn('id', $optionIds)->when($lockPricing, fn ($q) => $q->orderBy('id')->lockForUpdate())->get()->keyBy('id');

        $lines = [];
        $subtotal = 0.0;

        foreach ($items as $index => $item) {
            /** @var Product|null $product */
            $product = $products->get($item['product_id']);
            if (!$product || !$product->is_active) {
                throw new OrderException('Salah satu produk tidak ditemukan atau sudah tidak aktif.');
            }

            $quantity = (int) $item['quantity'];
            $unitPrice = (float) $product->price;

            $variant=null;
            if (!empty($item['variant_id'])) {
                $variant = ProductVariant::where('product_id', $product->id)->where('is_active', true)
                    ->when($lockPricing, fn ($q) => $q->lockForUpdate())->find($item['variant_id']);
                if (!$variant) {
                    throw new OrderException("Varian untuk {$product->name} tidak valid.");
                }
                $unitPrice = (float) $variant->price;
            }

            // Modifiers: validated against what is actually attached to the product
            $allowedModifiers = $product->modifiers->filter(fn ($m) => $m->is_active && (int) $m->store_id === (int) $store->id)->keyBy('id');
            if(!$variant&&$product->has_variants&&$product->variants()->where('is_active',true)->where(fn($q)=>$q->whereNotNull('modifier_group_ids')->orWhereNotNull('modifier_option_ids'))->exists())throw new OrderException('Varian wajib untuk kebijakan modifier.',409);
            if($variant?->modifier_group_ids!==null){
                try{$ids=VariantModifierPolicy::resolve($allowedModifiers->keys()->map(fn($id)=>(int)$id)->all(),$variant->modifier_group_ids);}
                catch(\InvalidArgumentException){throw new OrderException('Kebijakan modifier varian perlu ditinjau.',409);}
                $allowedModifiers=$allowedModifiers->only($ids);
            }
            $variantOptions=null;
            if($variant?->modifier_option_ids!==null){
                $activeOptions=ModifierOption::whereIn('modifier_id',$allowedModifiers->keys())->where('is_active',true)
                    ->orderBy('id')->when($lockPricing,fn($q)=>$q->lockForUpdate())->get(['id','modifier_id'])->groupBy('modifier_id');
                $shape=$allowedModifiers->map(fn($m)=>['id'=>(int)$m->id,'min'=>max((int)$m->min_selections,$m->is_required?1:0),
                    'max'=>(int)$m->max_selections,'options'=>($activeOptions->get($m->id)??collect())->pluck('id')->map(fn($id)=>(int)$id)->all()])->values()->all();
                try{$variantOptions=VariantOptionPolicy::resolve($shape,$variant->modifier_option_ids);}
                catch(\InvalidArgumentException){throw new OrderException('Kebijakan opsi varian perlu ditinjau.',409);}
            }
            $selected = [];
            $perModifierCount = [];
            $selectedIds = [];

            foreach ($item['modifiers'] ?? [] as $mod) {
                $option = $options->get($mod['modifier_option_id']);
                if (!$option || !$option->is_active || !$allowedModifiers->has($option->modifier_id)||($variantOptions!==null&&!in_array((int)$option->id,$variantOptions[$option->modifier_id]??[],true))) {
                    throw new OrderException("Opsi tambahan untuk {$product->name} tidak valid.");
                }
                if (isset($selectedIds[$option->id])) {
                    throw new OrderException('Opsi tambahan tidak boleh dipilih dua kali.');
                }
                $selectedIds[$option->id] = true;
                $modifier = $allowedModifiers->get($option->modifier_id);
                $perModifierCount[$modifier->id] = ($perModifierCount[$modifier->id] ?? 0) + 1;
                $selected[] = [
                    'modifier_option_id' => $option->id,
                    'name' => "{$modifier->name}: {$option->name}",
                    'price' => (float) $option->price,
                ];
            }

            foreach ($allowedModifiers as $modifier) {
                if (!$modifier->is_active) {
                    continue;
                }
                $count = $perModifierCount[$modifier->id] ?? 0;
                $min = max((int) $modifier->min_selections, $modifier->is_required ? 1 : 0);
                if ($count < $min) {
                    throw new OrderException("Pilih opsi \"{$modifier->name}\" untuk {$product->name}.");
                }
                if ($modifier->max_selections > 0 && $count > $modifier->max_selections) {
                    throw new OrderException("Opsi \"{$modifier->name}\" untuk {$product->name} maksimal {$modifier->max_selections} pilihan.");
                }
            }

            $modifiersPerUnit = array_sum(array_column($selected, 'price'));
            $gross = ($unitPrice + $modifiersPerUnit) * $quantity;
            $itemDiscount = min((float) ($item['discount_amount'] ?? 0), $gross);
            $lineSubtotal = $gross - $itemDiscount;

            $subtotal += $lineSubtotal;
            $lines[] = [
                'index' => $index,
                'product' => $product,
                'variant_id' => $item['variant_id'] ?? null,
                'name' => $product->name,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount_amount' => $itemDiscount,
                'subtotal' => $lineSubtotal,
                'notes' => $item['notes'] ?? null,
                'modifiers' => $selected,
            ];
        }

        // Voucher (computed from the voucher only) or a manual discount (caller must authorise it)
        $discount = null;
        $discountAmount = 0.0;

        if ($discountId) {
            $discount = Discount::where('store_id', $store->id)
                ->when($lockPricing, fn ($query) => $query->lockForUpdate())->find($discountId);
            if (!$discount) {
                throw new OrderException('Voucher tidak ditemukan.');
            }
            if ($reason = $discount->invalidReason($subtotal)) {
                throw new OrderException($reason);
            }
            $discountAmount = $discount->calculateDiscount($subtotal);
        } elseif ($manualDiscount > 0) {
            $discountAmount = round(min($manualDiscount, $subtotal));
        }

        $afterDiscount = $subtotal - $discountAmount;

        $settings = $store->settings;
        $serviceCharge = 0.0;
        if ($settings['service_charge_enabled'] ?? false) {
            $pct = (float) ($settings['service_charge_percentage'] ?? ($store->service_charge ?? 0));
            $serviceCharge = round($afterDiscount * ($pct / 100));
        }

        // Tax is either added on top (exclusive, default) or already part of the shelf prices (inclusive)
        $tax = 0.0;
        $taxRate = (float) ($store->tax_rate ?? 0);
        $taxInclusive = (bool) ($settings['tax_inclusive'] ?? false);
        if (($settings['tax_enabled'] ?? false) && $taxRate > 0) {
            $tax = $taxInclusive
                ? round($afterDiscount - $afterDiscount / (1 + $taxRate / 100))
                : round($afterDiscount * ($taxRate / 100));
        }

        return [
            'lines' => $lines,
            'subtotal' => round($subtotal),
            'discount_amount' => $discountAmount,
            'tax_amount' => $tax,
            'service_charge' => $serviceCharge,
            'total' => round($afterDiscount + ($taxInclusive ? 0 : $tax) + $serviceCharge),
            'discount' => $discount,
        ];
    }

    /**
     * Stock needed per product across all cart lines (the same product may appear on several
     * lines with different modifiers) vs. what is on the shelf.
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function assertStock(array $lines, bool $lock = false, ?int $warehouseId = null): void
    {
        try{$needed=StockArithmetic::grouped(array_map(fn($line)=>['product_id'=>$line['product']->id,
            'variant_id'=>$line['variant_id']??null,'quantity'=>$line['quantity']],$lines));}
        catch(\InvalidArgumentException $e){throw new OrderException('Kuantitas stok tidak valid.');}
        $errors=[];
        foreach($needed as $productId=>$variants){
            $product=Product::query()->when($lock,fn($q)=>$q->lockForUpdate())->find($productId);
            if(!$product)throw new OrderException('Produk tidak tersedia.',409);
            try{WarehouseSalePolicy::sale($warehouseId,(bool)config('mobile_checkout.warehouse_sale_routing_enabled'),(bool)$product->track_stock,(bool)$product->warehouse_tracking);}
            catch(\InvalidArgumentException){throw new OrderException('Produk belum dialokasikan ke lokasi atau pilot nonaktif.',409);}
            if($product->warehouse_tracking)app(WarehouseStock::class)->assertDefaultAvailable($product,$variants,$lock,$warehouseId);
            if(VariantStock::isVariant($product)){
                app(VariantStock::class)->assertAvailable($product,$variants,$lock);
            }elseif($product->track_stock&&$product->stock_quantity<array_sum($variants)){
                $errors[]="Stok {$product->name} tidak mencukupi.";
            }
        }

        if ($errors) {
            throw new OrderException(implode('. ', $errors), 422, ['stock' => $errors]);
        }
    }

    /**
     * Create an unpaid order. Idempotent per `idempotency_key`.
     */
    public function create(User $user, Shift $shift, array $data, bool $lockPricing = false): Order
    {
        return DB::transaction(function () use ($user, $shift, $data) {
            $user = PosWriteGuard::operator($user);
            $shift = Shift::where('store_id', $user->store_id)->where('user_id', $user->id)
                ->whereKey($shift->id)->lockForUpdate()->first();
            if (!$shift || !$shift->isOpen()) {
                throw new OrderException('Shift asal order tidak aktif.', 409);
            }
            $store = Store::whereKey($user->store_id)->lockForUpdate()->firstOrFail();
            if (!$store->is_active) {
                throw new OrderException('Toko tidak aktif.', 403);
            }
            $user->setRelation('store', $store);

            $key = $data['idempotency_key'] ?? null;
            if ($key !== null && $key !== '') {
                try {
                    $hash = WebOrderFingerprint::hash($data);
                } catch (\InvalidArgumentException|\JsonException $e) {
                    throw new OrderException('Data order tidak valid.');
                }
                $claimed = DB::table('pos_web_request_keys')->insertOrIgnore([
                    'request_key' => $key,
                    'store_id' => $store->id,
                    'user_id' => $user->id,
                    'payload_hash' => $hash,
                    'created_at' => now(),
                ]);
                $claim = DB::table('pos_web_request_keys')->where('request_key', $key)->lockForUpdate()->first();
                if (!$claim || (int) $claim->store_id !== (int) $store->id ||
                    (int) $claim->user_id !== (int) $user->id ||
                    !hash_equals($claim->payload_hash, $hash)) {
                    throw new OrderException('Kunci order tidak tersedia untuk permintaan ini.', 409);
                }
                $existing = Order::withTrashed()->where('idempotency_key', $key)->lockForUpdate()->first();
                if (!$claimed || $existing) {
                    // Historical keys without a fingerprint cannot be proven equivalent.
                    if (!$existing || $existing->trashed() || $claim->order_id === null ||
                        (int) $claim->order_id !== (int) $existing->id ||
                        (int) $existing->store_id !== (int) $store->id ||
                        (int) $existing->user_id !== (int) $user->id) {
                        throw new OrderException('Kunci order lama atau tidak konsisten. Rekonsiliasi melalui daftar order.', 409);
                    }
                    return $existing->load('items.modifiers');
                }
            } else {
                $key = null;
            }

            if ((!empty($data['discount_id']) || !empty($data['discount_amount']) ||
                collect($data['items'])->contains(fn ($item) => (float) ($item['discount_amount'] ?? 0) > 0))
                && !$user->checkPermissionTo('apply_discount', 'web')) {
                throw new OrderException('Tidak memiliki izin diskon.', 403);
            }

            $manual = 0.0;
            if (empty($data['discount_id']) && !empty($data['discount_amount']) && $user->checkPermissionTo('apply_discount', 'web')) {
                $manual = (float) $data['discount_amount'];
            }

            $priced = $this->price($store, $data['items'], $data['discount_id'] ?? null, $manual, true);
            try{$warehouseId=WarehouseSalePolicy::requested($data['warehouse_id']??null);}
            catch(\InvalidArgumentException){throw new OrderException('Lokasi penjualan tidak valid.',422);}
            $this->validateRoute((int)$store->id,$warehouseId,true);
            $this->assertStock($priced['lines'], true,$warehouseId);

            if ($priced['discount']) {
                $reserved = Discount::where('store_id', $store->id)->whereKey($priced['discount']->id)
                    ->where('is_active', true)
                    ->where(fn ($query) => $query->whereNull('usage_limit')->orWhereColumn('usage_count', '<', 'usage_limit'))
                    ->increment('usage_count');
                if ($reserved !== 1) {
                    throw new OrderException('Kuota voucher telah habis.');
                }
            }
            $order = Order::create([
                'store_id' => $store->id,
                'shift_id' => $shift->id,
                'warehouse_id' => $warehouseId,
                'user_id' => $user->id,
                'customer_id' => $data['customer_id'] ?? null,
                'discount_id' => $priced['discount']?->id,
                'order_number' => $store->generateOrderNumber(),
                'order_type' => $data['order_type'],
                'table_number' => $data['order_type'] === 'dine_in' ? ($data['table_number'] ?? null) : null,
                'status' => 'pending',
                'payment_status' => 'unpaid',
                'subtotal' => $priced['subtotal'],
                'discount_amount' => $priced['discount_amount'],
                'tax_amount' => $priced['tax_amount'],
                'service_charge' => $priced['service_charge'],
                'total' => $priced['total'],
                'notes' => $data['notes'] ?? null,
                'idempotency_key' => $key,
            ]);

            foreach ($priced['lines'] as $line) {
                $orderItem = OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $line['product']->id,
                    'variant_id' => $line['variant_id'],
                    'name' => $line['name'],
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'discount_amount' => $line['discount_amount'],
                    'tax_amount' => 0,
                    'subtotal' => $line['subtotal'],
                    'notes' => $line['notes'],
                    'kitchen_status' => 'pending',
                ]);

                foreach ($line['modifiers'] as $modifier) {
                    OrderItemModifier::create([
                        'order_item_id' => $orderItem->id,
                        'modifier_option_id' => $modifier['modifier_option_id'],
                        'name' => $modifier['name'],
                        'price' => $modifier['price'],
                    ]);
                }
            }

            if ($key !== null) {
                $linked = DB::table('pos_web_request_keys')->where('request_key', $key)
                    ->whereNull('order_id')->update(['order_id' => $order->id]);
                if ($linked !== 1) {
                    throw new OrderException('Ledger kunci order tidak konsisten.', 409);
                }
            }

            ActivityLogger::log('order', 'created', "Membuat order {$order->order_number}", $order, [
                'total' => (float) $order->total,
                'items' => count($priced['lines']),
            ], $user);

            return $order->load('items.modifiers');
        }, 3);
    }

    /**
     * Take payment. `payments` = [{payment_method, amount, reference?, notes?}].
     *
     * Cash is the only method that may exceed the bill (the excess is change). Cash rows are stored
     * net of change in `amount` (so shift cash & reports are right) with the handed-over sum in
     * `tendered_amount`.
     */
    public function pay(Order $order, User $user, array $payments): Order
    {
        return DB::transaction(function () use ($order, $user, $payments) {
            // Lock the shift first, matching mobile checkout and shift close.
            $shift = Shift::where('store_id', $user->store_id)->whereKey($order->shift_id)
                ->lockForUpdate()->first();
            $order = Order::where('store_id', $user->store_id)->lockForUpdate()->findOrFail($order->id);
            if (!$shift || !$shift->isOpen() || (int) $order->shift_id !== (int) $shift->id) {
                throw new OrderException('Shift asal order tidak aktif. Hubungi supervisor.', 409);
            }

            if($order->credit_state!==null)throw new OrderException('Gunakan lifecycle piutang POS.',409);
            if ($order->payment_status === 'paid') {
                throw new OrderException('Order sudah dibayar.');
            }
            if ($order->status === 'cancelled') {
                throw new OrderException('Order sudah dibatalkan.');
            }

            $total = (float) $order->total;
            $cashTendered = 0.0;
            $nonCash = 0.0;
            $cashRef = null;
            $cashNotes = null;
            $rows = [];

            foreach ($payments as $p) {
                $amount = (float) $p['amount'];
                if ($amount <= 0) {
                    throw new OrderException('Jumlah pembayaran harus lebih dari 0.');
                }
                if ($p['payment_method'] === 'cash') {
                    $cashTendered += $amount;
                    $cashRef ??= $p['reference'] ?? null;
                    $cashNotes ??= $p['notes'] ?? null;
                } else {
                    $nonCash += $amount;
                    $rows[] = [
                        'payment_method' => $p['payment_method'],
                        'amount' => $amount,
                        'tendered_amount' => $amount,
                        'reference' => $p['reference'] ?? null,
                        'notes' => $p['notes'] ?? null,
                    ];
                }
            }

            if ($nonCash > $total + 0.5) {
                throw new OrderException('Pembayaran non-tunai melebihi total tagihan.');
            }

            $cashDue = max(0.0, $total - $nonCash);
            if ($cashTendered + 0.5 < $cashDue) {
                $short = number_format($cashDue - $cashTendered, 0, ',', '.');
                throw new OrderException("Pembayaran kurang Rp {$short}.");
            }

            if ($cashDue > 0) {
                $rows[] = [
                    'payment_method' => 'cash',
                    'amount' => $cashDue,
                    'tendered_amount' => $cashTendered,
                    'reference' => $cashRef,
                    'notes' => $cashNotes,
                ];
            }

            $change = $cashDue > 0 ? max(0.0, $cashTendered - $cashDue) : 0.0;

            foreach ($rows as $row) {
                Payment::create($row + ['order_id' => $order->id, 'user_id' => $user->id]);
            }

            $order->paid_amount = $nonCash + ($cashDue > 0 ? $cashTendered : 0);
            $order->change_amount = $change;
            $order->payment_status = 'paid';
            $order->save();

            $this->validateRoute((int)$order->store_id,$order->warehouse_id,true);
            // Deduct stock now (re-checked under lock) — a paid order owns its stock.
            $order->load('items.product');
            if($order->items->contains(fn($i)=>!$i->product))throw new OrderException('Produk order sudah tidak tersedia.',409);
            $this->assertStock(
                $order->items->map(fn ($i) => ['product' => $i->product, 'quantity' => $i->quantity,'variant_id'=>$i->variant_id])->all(),
                lock: true, warehouseId: $order->warehouse_id
            );
            $this->deductStock($order, $user);
            app(StandardCostSnapshots::class)->sale($order);
            app(ActualInventoryCost::class)->sale($order);
            app(AccountingJournal::class)->sale($order,$user);
            app(InventoryGl::class)->syncOrder($order,$user,'sale');

            $kitchenEnabled = (bool) ($order->store->settings['kitchen_display_enabled'] ?? false);
            if ($kitchenEnabled && in_array($order->order_type, ['dine_in', 'takeaway'], true)) {
                $order->status = 'processing';
                $order->save();
            } else {
                $order->complete();
            }

            ActivityLogger::log('order', 'paid', "Pembayaran order {$order->order_number}", $order, [
                'total' => $total,
                'methods' => collect($rows)->pluck('payment_method')->unique()->values()->all(),
                'change' => $change,
            ], $user);

            return $order->fresh(['items.modifiers', 'payments', 'customer']);
        });
    }

    /**
     * Cancel an order.
     *  - unpaid  → simply cancelled (voucher usage released)
     *  - paid but not yet served → void: stock is restored and the sale is marked refunded
     *  - completed → not allowed here (use refund())
     */
    public function cancel(Order $order, User $user, ?string $reason = null): Order
    {
        return DB::transaction(function () use ($order, $user, $reason) {
            $order = Order::where('store_id',$user->store_id)->lockForUpdate()->findOrFail($order->id);

            if ($order->status === 'cancelled') {
                throw new OrderException('Order sudah dibatalkan.');
            }
            if ($order->status === 'completed') {
                throw new OrderException('Order yang sudah selesai tidak bisa dibatalkan. Gunakan fitur refund.');
            }

            if($order->credit_state!==null)throw new OrderException('Gunakan pembatalan kredit yang disetujui.',409);
            $wasPaid = $order->payment_status === 'paid';
            if ($wasPaid && !$user->can('void_order')) {
                throw new OrderException('Anda tidak memiliki izin untuk membatalkan order yang sudah dibayar.', 403);
            }

            if ($wasPaid) {
                $this->restoreStock($order, $user, 'Void');
                app(StandardCostSnapshots::class)->reversal($order);
                app(ActualInventoryCost::class)->reversal($order);
                app(AccountingJournal::class)->reversal($order,$user);
                Refund::create([
                    'order_id' => $order->id,
                    'user_id' => $user->id,
                    'approved_by' => $user->id,
                    'amount' => $order->total,
                    'reason' => $reason ?: 'Void order',
                    'status' => 'approved',
                    'approved_at' => now(),
                ]);
                $order->payment_status = 'refunded';
            }

            if ($order->discount_id) {
                Discount::where('store_id', $order->store_id)->whereKey($order->discount_id)
                    ->where('usage_count', '>', 0)->decrement('usage_count');
            }

            $order->status = 'cancelled';
            $order->cancelled_at = now();
            $order->cancel_reason = $reason;
            $order->save();

            if($wasPaid)app(InventoryGl::class)->syncOrder($order,$user,'refund');
            ActivityLogger::log('order', 'cancelled', "Membatalkan order {$order->order_number}", $order, [
                'reason' => $reason,
                'was_paid' => $wasPaid,
            ], $user);

            return $order;
        });
    }

    /**
     * Refund a completed order: restores stock, reverses customer stats/points and takes it out of revenue.
     */
    public function refund(Order $order, User $user, string $reason): Order
    {
        return DB::transaction(function () use ($order, $user, $reason) {
            $order = Order::where('store_id',$user->store_id)->lockForUpdate()->findOrFail($order->id);

            if($order->credit_state!==null)throw new OrderException('Gunakan pembatalan kredit yang disetujui.',409);
            if ($order->payment_status !== 'paid') {
                throw new OrderException('Hanya order yang sudah dibayar yang bisa direfund.');
            }
            if ($order->status === 'cancelled') {
                throw new OrderException('Order sudah dibatalkan/direfund.');
            }

            $this->restoreStock($order, $user, 'Refund');
            app(StandardCostSnapshots::class)->reversal($order);
            app(ActualInventoryCost::class)->reversal($order);
            app(AccountingJournal::class)->reversal($order,$user);

            if ($order->status === 'completed' && $order->customer) {
                $order->customer->reversePurchase((float) $order->total, $order->store);
            }

            Refund::create([
                'order_id' => $order->id,
                'user_id' => $user->id,
                'approved_by' => $user->id,
                'amount' => $order->total,
                'reason' => $reason,
                'status' => 'approved',
                'approved_at' => now(),
            ]);

            if ($order->discount_id) {
                Discount::where('store_id', $order->store_id)->whereKey($order->discount_id)
                    ->where('usage_count', '>', 0)->decrement('usage_count');
            }

            $order->payment_status = 'refunded';
            $order->status = 'cancelled';
            $order->cancelled_at = now();
            $order->cancel_reason = "Refund: {$reason}";
            $order->save();

            app(InventoryGl::class)->syncOrder($order,$user,'refund');
            ActivityLogger::log('order', 'refunded', "Refund order {$order->order_number}", $order, [
                'amount' => (float) $order->total,
                'reason' => $reason,
            ], $user);

            return $order;
        });
    }

    /* ------------------------------------------------------------------ */

    public function issueCredit(Order $o,User $u): void
    {
        if(DB::transactionLevel()<1||$o->credit_state!==null||$o->status!=='pending'||$o->payment_status!=='unpaid'||
            (int)$o->store_id!==(int)$u->store_id||!DB::table('pos_credit_accounts')->where('store_id',$u->store_id)->where('order_id',$o->id)->exists())
            throw new OrderException('Scope penerbitan kredit tidak valid.',409);
        $this->validateRoute((int)$o->store_id,$o->warehouse_id,true);
        $o->load('items.product');
        if($o->items->contains(fn($i)=>!$i->product))throw new OrderException('Produk order sudah tidak tersedia.',409);
        $this->assertStock($o->items->map(fn($i)=>['product'=>$i->product,'quantity'=>$i->quantity,'variant_id'=>$i->variant_id])->all(),lock:true,warehouseId:$o->warehouse_id);
        DB::table('orders')->where('id',$o->id)->update(['credit_state'=>'open','status'=>'completed','completed_at'=>now(),'updated_at'=>now()]);
        $o->refresh();$o->load('items.product');
        $this->deductStock($o,$u);app(StandardCostSnapshots::class)->sale($o);app(ActualInventoryCost::class)->sale($o);
        app(InventoryGl::class)->syncOrder($o,$u,'sale');
        // No tender, drawer cash, fake refund or loyalty increment.
    }

    public function voidCredit(Order $o,User $u,string $reason): void
    {
        if(DB::transactionLevel()<1||$o->credit_state!=='open'||$o->status!=='completed'||(int)$o->store_id!==(int)$u->store_id||
            !DB::table('pos_credit_accounts as a')->join('pos_credit_entries as e','e.account_id','=','a.id')->where('a.store_id',$u->store_id)
                ->where('a.order_id',$o->id)->where('e.kind','void')->exists())throw new OrderException('Scope pembatalan kredit tidak valid.',409);
        DB::table('orders')->where('id',$o->id)->update(['credit_state'=>'void','status'=>'cancelled','cancelled_at'=>now(),'cancel_reason'=>$reason,'updated_at'=>now()]);
        $o->refresh();$o->load('items');
        // Never restore invented quantities when product tracking or stock mode changed.
        foreach($this->quantitiesByProduct($o->items) as $productId=>$qty){
            $p=Product::withTrashed()->where('store_id',$o->store_id)->whereKey($productId)->lockForUpdate()->first();
            $moves=\App\Models\StockLedger::where('store_id',$o->store_id)->where('product_id',$productId)
                ->where('reference_type','order')->where('reference_id',$o->id)->where('type','sale')->lockForUpdate()->get();
            if(!$p||(!$p->track_stock&&$moves->isNotEmpty())||($p->track_stock&&
                ($moves->isEmpty()||-$moves->sum('quantity')!==$qty||
                $moves->contains(fn($m)=>$m->quantity>=0||((bool)$m->variant_id!==VariantStock::isVariant($p))))))
                throw new OrderException('Bukti stok asli kredit tidak cocok; rekonsiliasi diperlukan.',409);
        }
        $this->restoreStock($o,$u,'Void kredit');
        app(StandardCostSnapshots::class)->reversal($o);app(ActualInventoryCost::class)->reversal($o);
        if($o->discount_id)Discount::where('store_id',$o->store_id)->whereKey($o->discount_id)->where('usage_count','>',0)->decrement('usage_count');
        app(InventoryGl::class)->syncOrder($o,$u,'refund');
    }

    public function validateRoute(int $storeId,?int $warehouseId,bool $lock=false): void
    {
        if($warehouseId===null)return;
        if(!WarehouseStock::enabled()||!config('mobile_checkout.warehouse_sale_routing_enabled')||
            !\App\Models\Warehouse::where('store_id',$storeId)->whereKey($warehouseId)->where('is_active',true)
                ->when($lock,fn($q)=>$q->lockForUpdate())->first())
            throw new OrderException('Gudang penjualan tidak tersedia.',409);
    }

    protected function deductStock(Order $order, User $user): void
    {
        $perProduct = $this->quantitiesByProduct($order->items);
        $low = [];

        foreach ($perProduct as $productId => $qty) {
            $product = Product::where('store_id',$order->store_id)->lockForUpdate()->find($productId);
            if (!$product || !$product->track_stock) {
                continue;
            }
            $wasAbove = $product->stock_quantity > $product->low_stock_threshold;
            if(VariantStock::isVariant($product)){
                $group=StockArithmetic::grouped($order->items->where('product_id',$productId)->map(fn($i)=>
                    ['product_id'=>$i->product_id,'variant_id'=>$i->variant_id,'quantity'=>$i->quantity])->values()->all());
                foreach($group[$productId] as $variant=>$count)app(VariantStock::class)->move($product,$variant,-$count,'sale',$user,
                    'Order #'.$order->order_number,'order',$order->id);
            }else{
                $product->adjustStock(-$qty, 'sale', "Order #{$order->order_number}", $user->id, 'order', $order->id);
            }

            if ($wasAbove && $product->stock_quantity <= $product->low_stock_threshold) {
                $low[] = $product;
            }
        }

        // Store preference (Pengaturan → Notifikasi); on unless explicitly switched off
        $alertsOn = (bool) (($order->store?->settings['notifications']['low_stock_alert'] ?? true));
        foreach ($alertsOn ? $low : [] as $product) {
            Notification::create([
                'store_id' => $order->store_id,
                'type' => 'stock',
                'title' => 'Stok menipis',
                'message' => "{$product->name} tersisa {$product->stock_quantity} {$product->unit} (batas {$product->low_stock_threshold}).",
                'action_url' => '/inventory',
            ]);
        }
    }

    protected function restoreStock(Order $order, User $user, string $label): void
    {
        $order->loadMissing('items');
        foreach ($this->quantitiesByProduct($order->items) as $productId => $qty) {
            $product = Product::withTrashed()->where('store_id',$order->store_id)->lockForUpdate()->find($productId);
            if ($product && $product->track_stock) {
                if(VariantStock::isVariant($product)){
                    $moves=\App\Models\StockLedger::where('store_id',$order->store_id)->where('product_id',$productId)
                        ->where('reference_type','order')->where('reference_id',$order->id)->where('type','sale')->orderBy('variant_id')->get();
                    if($moves->isEmpty()||-$moves->sum('quantity')!==$qty||$moves->contains(fn($m)=>!$m->variant_id||$m->quantity>=0))
                        throw new OrderException('Bukti mutasi varian tidak konsisten.',409);
                    foreach($moves as $m)app(VariantStock::class)->move($product,(int)$m->variant_id,-(int)$m->quantity,
                        'refund',$user,$label.' order #'.$order->order_number,'order',$order->id);
                }else{
                    $product->adjustStock($qty, 'refund', "{$label} order #{$order->order_number}", $user->id, 'order', $order->id);
                }
            }
        }
    }

    /**
     * @param  Collection<int, OrderItem>  $items
     * @return array<int, int>
     */
    protected function quantitiesByProduct(Collection $items): array
    {
        $out = [];
        foreach ($items as $item) {
            $out[$item->product_id] = ($out[$item->product_id] ?? 0) + (int) $item->quantity;
        }

        ksort($out,SORT_NUMERIC);
        return $out;
    }
}
