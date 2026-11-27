<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shift;
use App\Models\Table;
use App\Services\OrderException;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class POSController extends Controller
{
    public function __construct(private readonly OrderService $orders)
    {
    }

    /**
     * Display POS interface
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $storeId = $user->store_id;

        // Check if user has open shift
        $currentShift = Shift::getCurrentShift($user->id);

        $categories = Category::where('store_id', $storeId)
            ->active()
            ->ordered()
            ->get(['id', 'name', 'slug']);

        $products = Product::where('store_id', $storeId)
            ->active()
            ->with(['category:id,name','variants'=>fn($q)=>$q->where('is_active',true), 'modifiers' => fn ($q) => $q->active(), 'modifiers.options' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('name')
            ->get();

        $customers = Customer::where('store_id', $storeId)
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name', 'phone', 'loyalty_points']);

        // Held / parked orders: created but not paid yet
        $openOrders = Order::where('store_id', $storeId)
            ->where('status', 'pending')
            ->where('payment_status', 'unpaid')
            ->with(['items:id,order_id,name,quantity', 'customer:id,name'])
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get();

        // Tables: every active table, flagged when an unfinished order is sitting on it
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
            ->get(['id', 'name', 'code', 'type', 'value', 'min_order as min_order_amount', 'max_discount']);

        $locations=config('mobile_checkout.warehouse_sale_routing_enabled')&&\App\Services\WarehouseStock::enabled()
            ?\App\Models\Warehouse::where('store_id',$storeId)->where('is_active',true)->orderBy('name')->limit(201)->get(['id','name']):collect();
        if($locations->count()>200)$locations=collect();
        return Inertia::render('POS/Index', [
            'warehouseOptions'=>$locations,
            'categories' => $categories,
            'products' => $products,
            'customers' => $customers,
            'openOrders' => $openOrders,
            'currentShift' => $currentShift,
            'store' => $user->store,
            'tables' => $tables,
            'discounts' => $discounts,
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
            'table_number' => ['nullable', 'string', 'max:50'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'discount_id' => ['nullable', 'exists:discounts,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'warehouse_id'=>['nullable','integer','min:1'],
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
            'payments' => ['required', 'array', 'min:1'],
            'payments.*.payment_method' => ['required', 'in:cash,card,transfer,qris,other'],
            'payments.*.amount' => ['required', 'numeric', 'gt:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:255'],
            'payments.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();

        if ($order->store_id !== $user->store_id) {
            return $this->fail('Order tidak ditemukan.', 404);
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
     * Cancel/void order
     */
    public function cancelOrder(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $user = $request->user();

        if ($order->store_id !== $user->store_id) {
            return $this->fail('Order tidak ditemukan.', 404);
        }

        try {
            $this->orders->cancel($order, $user, $validated['reason'] ?? null);
        } catch (OrderException $e) {
            return $this->fail($e->getMessage(), $e->status, $e->errors);
        }

        return response()->json([
            'success' => true,
            'message' => 'Order berhasil dibatalkan.',
        ]);
    }

    /**
     * Refund a completed order (permission: refund_orders)
     */
    public function refundOrder(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $user = $request->user();

        if ($order->store_id !== $user->store_id) {
            return $this->fail('Order tidak ditemukan.', 404);
        }

        try {
            $this->orders->refund($order, $user, $validated['reason']);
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
        $search = (string) $request->get('q', '');

        $products = Product::where('store_id', $user->store_id)
            ->active()
            ->search($search)
            ->with(['category:id,name', 'modifiers.options'])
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
        $search = (string) $request->get('q', '');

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
}
