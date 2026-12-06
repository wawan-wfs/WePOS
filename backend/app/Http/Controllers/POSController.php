<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shift;
use App\Models\Table;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\OrderException;
use App\Services\OrderService;
use App\Services\QrisGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class POSController extends Controller
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly QrisGatewayService $qris,
    ) {
    }

    /**
     * Display POS interface
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $storeId = (int) $user->store_id;
        $currentShift = Shift::getCurrentShift($user->id);

        return Inertia::render('POS/Index', [
            ...$this->loadPosCatalog($storeId),
            ...$this->loadPosFloorAndPromos($storeId),
            'currentShift' => $currentShift,
            'store' => $user->store,
            'blindShiftClose' => (bool) ($user->store?->settings['blind_shift_close'] ?? false),
            'qrisProvider' => (string) ($user->store?->settings['qris_provider'] ?? 'manual'),
        ]);
    }

    /**
     * Create a new (unpaid) order
     */
    public function createOrder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.variant_id' => ['nullable', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
            'items.*.modifiers' => ['nullable', 'array'],
            'items.*.modifiers.*.modifier_option_id' => ['required', 'exists:modifier_options,id'],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'order_type' => ['required', 'in:dine_in,takeaway,delivery'],
            'sales_channel' => ['nullable', 'in:gofood,grabfood,shopeefood'],
            'table_number' => ['nullable', 'string', 'max:50'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'discount_id' => ['nullable', 'exists:discounts,id'],
            'loyalty_points' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $user = $request->user();

        if (!empty($validated['customer_id'])) {
            $belongs = Customer::where('store_id', $user->store_id)->whereKey($validated['customer_id'])->exists();
            if (!$belongs) {
                return $this->fail('Pelanggan tidak ditemukan.', 404);
            }
        }

        $currentShift = Shift::getCurrentShift($user->id);
        if (!$currentShift) {
            return $this->fail('Anda harus membuka shift terlebih dahulu.');
        }

        try {
            $order = $this->orders->create($user, $currentShift, $validated);
        } catch (OrderException $e) {
            return $this->fail($e->getMessage(), $e->status, $e->errors);
        }

        return response()->json([
            'success' => true,
            'order' => $order,
            'message' => 'Order berhasil dibuat.',
        ]);
    }

    /**
     * Process payment
     */
    public function processPayment(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'payments' => ['present', 'array'],
            'payments.*.payment_method' => ['required', 'in:cash,card,transfer,qris,other'],
            'payments.*.amount' => ['required', 'numeric', 'min:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:255'],
            'payments.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();

        if ($order->store_id !== $user->store_id) {
            return $this->fail('Order tidak ditemukan.', 404);
        }

        $currentShift = Shift::getCurrentShift($user->id);
        if (!$currentShift) {
            return $this->fail('Anda harus membuka shift terlebih dahulu.');
        }

        if ($order->shift_id !== $currentShift->id) {
            $originalShift = $order->shift_id ? Shift::find($order->shift_id) : null;
            if (!$originalShift || $originalShift->status !== 'open') {
                $order->shift_id = $currentShift->id;
                $order->save();
            }
        }

        try {
            $paid = $this->orders->pay($order, $user, $validated['payments']);
        } catch (OrderException $e) {
            return $this->fail($e->getMessage(), $e->status, $e->errors);
        }

        return response()->json([
            'success' => true,
            'order' => $paid,
            'message' => 'Pembayaran berhasil.',
        ]);
    }

    /**
     * Generate dynamic QRIS payload for an unpaid order.
     */
    public function generateQris(Request $request, Order $order): JsonResponse
    {
        $user = $request->user();
        if ($order->store_id !== $user->store_id) {
            return $this->fail('Order tidak ditemukan.', 404);
        }

        $validated = $request->validate([
            'amount' => ['nullable', 'numeric', 'min:1'],
        ]);

        try {
            $tx = $this->qris->generateForOrder($order, isset($validated['amount']) ? (float) $validated['amount'] : null);
        } catch (OrderException $e) {
            return $this->fail($e->getMessage(), $e->status, $e->errors);
        }

        return response()->json([
            'success' => true,
            'transaction' => [
                'id' => $tx->id,
                'order_id' => $tx->order_id,
                'provider' => $tx->provider,
                'external_id' => $tx->external_id,
                'qr_string' => $tx->qr_string,
                'amount' => (float) $tx->amount,
                'status' => $tx->status,
                'expires_at' => $tx->expires_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Poll current dynamic QRIS payment status for an order.
     */
    public function qrisStatus(Request $request, Order $order): JsonResponse
    {
        if ($order->store_id !== $request->user()->store_id) {
            return $this->fail('Order tidak ditemukan.', 404);
        }

        $tx = $order->paymentTransactions()->latest('id')->first();

        return response()->json([
            'success' => true,
            'payment_status' => $order->payment_status,
            'transaction' => $tx ? [
                'id' => $tx->id,
                'order_id' => $tx->order_id,
                'provider' => $tx->provider,
                'external_id' => $tx->external_id,
                'amount' => (float) $tx->amount,
                'status' => $tx->status,
                'paid_at' => $tx->paid_at?->toIso8601String(),
                'expires_at' => $tx->expires_at?->toIso8601String(),
            ] : null,
            'order' => $order->payment_status === 'paid' ? $order->load('items.modifiers', 'payments', 'customer') : null,
        ]);
    }

    /**
     * Get order details
     */
    public function getOrder(Request $request, Order $order): JsonResponse
    {
        if ($order->store_id !== $request->user()->store_id) {
            return $this->fail('Order tidak ditemukan.', 404);
        }

        return response()->json([
            'success' => true,
            'order' => $order->load('items.modifiers', 'payments', 'customer'),
        ]);
    }

    /**
     * Append new items to an unpaid open bill.
     */
    public function appendOrderItems(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.variant_id' => ['nullable', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
            'items.*.modifiers' => ['nullable', 'array'],
            'items.*.modifiers.*.modifier_option_id' => ['required', 'exists:modifier_options,id'],
        ]);

        $user = $request->user();
        if ($order->store_id !== $user->store_id) {
            return $this->fail('Order tidak ditemukan.', 404);
        }

        try {
            $updated = $this->orders->addItems($order, $user, $validated['items']);
        } catch (OrderException $e) {
            return $this->fail($e->getMessage(), $e->status, $e->errors);
        }

        return response()->json([
            'success' => true,
            'order' => $updated,
            'message' => 'Item berhasil ditambahkan ke tagihan.',
        ]);
    }

    /**
     * Move an active dine-in order to another table.
     */
    public function moveTable(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'table_number' => ['required', 'string', 'max:50'],
        ]);

        $user = $request->user();
        if ($order->store_id !== $user->store_id) {
            return $this->fail('Order tidak ditemukan.', 404);
        }

        try {
            $updated = $this->orders->moveTable($order, $user, $validated['table_number']);
        } catch (OrderException $e) {
            return $this->fail($e->getMessage(), $e->status, $e->errors);
        }

        return response()->json([
            'success' => true,
            'order' => $updated,
            'message' => "Meja dipindahkan ke {$validated['table_number']}.",
        ]);
    }

    /**
     * Split selected item quantities from an unpaid order into a new unpaid bill.
     */
    public function splitOrder(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.order_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
        ]);

        $user = $request->user();
        if ($order->store_id !== $user->store_id) {
            return $this->fail('Order tidak ditemukan.', 404);
        }

        $shift = Shift::getCurrentShift($user->id);
        if (!$shift) {
            return $this->fail('Anda harus membuka shift terlebih dahulu.');
        }

        try {
            $result = $this->orders->splitByItems($order, $user, $shift, $validated['items']);
        } catch (OrderException $e) {
            return $this->fail($e->getMessage(), $e->status, $e->errors);
        }

        return response()->json([
            'success' => true,
            'parent_order' => $result['parent'],
            'split_order' => $result['child'],
            'message' => "Tagihan berhasil dipisah menjadi #{$result['child']->order_number}.",
        ]);
    }

    /**
     * Verify a 6-digit supervisor PIN for restricted POS actions.
     */
    public function verifyPin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pin' => ['required', 'digits:6'],
            'permission' => ['required', 'in:apply_discount,void_order,refund_orders'],
        ]);

        $user = $request->user();
        $supervisor = User::findSupervisorByPin($user->store_id, $validated['pin'], $validated['permission']);

        if (!$supervisor) {
            return $this->fail('PIN supervisor salah atau tidak memiliki izin untuk aksi ini.', 422);
        }

        ActivityLogger::log('pos', 'pin_verified', "Otorisasi PIN oleh {$supervisor->name}", $supervisor, [
            'requested_by' => $user->id,
            'permission' => $validated['permission'],
        ], $user);

        return response()->json([
            'success' => true,
            'supervisor' => [
                'id' => $supervisor->id,
                'name' => $supervisor->name,
            ],
        ]);
    }

    /**
     * Cancel/void order
     */
    public function cancelOrder(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
            'supervisor_pin' => ['nullable', 'digits:6'],
        ]);

        $user = $request->user();

        if ($order->store_id !== $user->store_id) {
            return $this->fail('Order tidak ditemukan.', 404);
        }

        $approver = null;
        if (!empty($validated['supervisor_pin'])) {
            $approver = User::findSupervisorByPin($user->store_id, $validated['supervisor_pin'], 'void_order');
            if (!$approver) {
                return $this->fail('PIN supervisor tidak valid atau tidak memiliki izin void order.', 403);
            }
        }

        try {
            $this->orders->cancel($order, $user, $validated['reason'] ?? null, $approver);
        } catch (OrderException $e) {
            return $this->fail($e->getMessage(), $e->status, $e->errors);
        }

        return response()->json([
            'success' => true,
            'message' => 'Order berhasil dibatalkan.',
        ]);
    }

    /**
     * Refund a completed order (permission: refund_orders or valid supervisor PIN)
     */
    public function refundOrder(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'supervisor_pin' => ['nullable', 'digits:6'],
        ]);

        $user = $request->user();

        if ($order->store_id !== $user->store_id) {
            return $this->fail('Order tidak ditemukan.', 404);
        }

        $approver = null;
        if (!$user->can('refund_orders')) {
            if (empty($validated['supervisor_pin'])) {
                return $this->fail('Diperlukan izin refund atau PIN supervisor 6 digit.', 403);
            }
            $approver = User::findSupervisorByPin($user->store_id, $validated['supervisor_pin'], 'refund_orders');
            if (!$approver) {
                return $this->fail('PIN supervisor salah atau tidak memiliki izin refund.', 403);
            }
        }

        try {
            $this->orders->refund($order, $user, $validated['reason'], $approver);
        } catch (OrderException $e) {
            return $this->fail($e->getMessage(), $e->status, $e->errors);
        }

        return response()->json([
            'success' => true,
            'message' => 'Order berhasil direfund.',
        ]);
    }

    /**
     * Search products
     */
    public function searchProducts(Request $request): JsonResponse
    {
        $user = $request->user();
        $search = (string) $request->input('q', '');

        $products = Product::where('store_id', $user->store_id)
            ->active()
            ->search($search)
            ->with([
                'category:id,name',
                'variants' => fn ($q) => $q->where('is_active', true)->orderBy('id'),
                'modifiers.options',
            ])
            ->limit(20)
            ->get();

        return response()->json([
            'success' => true,
            'products' => $products,
        ]);
    }

    /**
     * Search customers
     */
    public function searchCustomers(Request $request): JsonResponse
    {
        $user = $request->user();
        $search = (string) $request->input('q', '');

        $customers = Customer::where('store_id', $user->store_id)
            ->search($search)
            ->limit(10)
            ->get(['id', 'name', 'phone', 'email', 'loyalty_points']);

        return response()->json([
            'success' => true,
            'customers' => $customers,
        ]);
    }

    /**
     * Create quick customer
     */
    public function createCustomer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $customer = Customer::create([
            'store_id' => $request->user()->store_id,
            'name' => $validated['name'],
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'customer' => $customer->only(['id', 'name', 'phone', 'email', 'loyalty_points']),
        ]);
    }

    private function fail(string $message, int $status = 422, array $errors = []): JsonResponse
    {
        return response()->json(array_filter([
            'success' => false,
            'message' => $message,
            'errors' => $errors ?: null,
        ], fn ($v) => $v !== null), $status);
    }

    /**
     * Load active categories, products (variants/modifiers/channel prices), and customers for the POS screen.
     *
     * @return array<string, mixed>
     */
    private function loadPosCatalog(int $storeId): array
    {
        $categories = Category::where('store_id', $storeId)
            ->active()
            ->ordered()
            ->get(['id', 'name', 'slug']);

        $products = Product::where('store_id', $storeId)
            ->active()
            ->with([
                'category:id,name',
                'variants' => fn ($q) => $q->where('is_active', true)->orderBy('id'),
                'modifiers' => fn ($q) => $q->active(),
                'modifiers.options' => fn ($q) => $q->where('is_active', true),
                'channelPrices' => fn ($q) => $q->where('is_active', true)->select(['id', 'product_id', 'channel', 'price']),
            ])
            ->orderBy('name')
            ->get();

        $customers = Customer::where('store_id', $storeId)
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name', 'phone', 'loyalty_points']);

        return [
            'categories' => $categories,
            'products' => $products,
            'customers' => $customers,
        ];
    }

    /**
     * Load open bills, floor tables, and active promo/discount options for the POS screen.
     *
     * @return array<string, mixed>
     */
    private function loadPosFloorAndPromos(int $storeId): array
    {
        $openOrders = Order::where('store_id', $storeId)
            ->where('status', 'pending')
            ->where('payment_status', 'unpaid')
            ->with(['items:id,order_id,product_id,variant_id,name,quantity,unit_price,subtotal', 'customer:id,name,phone'])
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get();

        $busyTables = Order::where('store_id', $storeId)
            ->active()
            ->whereNotNull('table_number')
            ->pluck('table_number')
            ->all();

        $tables = Table::where('store_id', $storeId)
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'capacity', 'zone', 'status'])
            ->map(fn ($t) => [
                'id' => $t->id,
                'name' => $t->name,
                'capacity' => $t->capacity,
                'zone' => $t->zone,
                'occupied' => in_array($t->name, $busyTables, true) || $t->status === 'occupied',
            ]);

        $discounts = Discount::where('store_id', $storeId)
            ->where('is_active', true)
            ->valid()
            ->where(fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('usage_count', '<', 'usage_limit'))
            ->get([
                'id',
                'name',
                'code',
                'type',
                'rule_type',
                'auto_apply',
                'value',
                'min_order as min_order_amount',
                'max_discount',
                'schedule_days',
                'start_time',
                'end_time',
                'buy_qty',
                'get_qty',
                'target_product_ids',
                'target_category_ids',
            ]);

        return [
            'openOrders' => $openOrders,
            'tables' => $tables,
            'discounts' => $discounts,
        ];
    }
}
