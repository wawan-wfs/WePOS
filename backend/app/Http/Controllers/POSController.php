<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemModifier;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shift;
use App\Models\Table;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class POSController extends Controller
{
    /**
     * Display POS interface
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $storeId = $user->store_id;

        // Check if user has open shift
        $currentShift = Shift::getCurrentShift($user->id);

        // Get categories with products
        $categories = Category::where('store_id', $storeId)
            ->active()
            ->ordered()
            ->get(['id', 'name', 'slug']);

        // Get all active products
        $products = Product::where('store_id', $storeId)
            ->active()
            ->with(['category:id,name', 'modifiers.options'])
            ->orderBy('name')
            ->get();

        // Get recent customers
        $customers = Customer::where('store_id', $storeId)
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name', 'phone']);

        // Get open orders (held/parked)
        $openOrders = Order::where('store_id', $storeId)
            ->where('status', 'pending')
            ->where('payment_status', 'unpaid')
            ->with('items.product:id,name')
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        // Get available tables
        $tables = Table::where('store_id', $storeId)
            ->where('status', 'available')
            ->orderBy('name')
            ->get(['id', 'name', 'capacity', 'zone']);

        // Get active discounts
        $discounts = Discount::where('store_id', $storeId)
            ->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('start_date')
                    ->orWhere('start_date', '<=', now());
            })
            ->where(function ($q) {
                $q->whereNull('end_date')
                    ->orWhere('end_date', '>=', now());
            })
            ->get(['id', 'name', 'code', 'type', 'value', 'min_order as min_order_amount']);

        return Inertia::render('POS/Index', [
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
     * Create a new order
     */
    public function createOrder(Request $request)
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.variant_id' => ['nullable', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
            'items.*.modifiers' => ['nullable', 'array'],
            'items.*.modifiers.*.modifier_option_id' => ['required', 'exists:modifier_options,id'],
            'items.*.modifiers.*.name' => ['required', 'string'],
            'items.*.modifiers.*.price' => ['required', 'numeric', 'min:0'],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'order_type' => ['required', 'in:dine_in,takeaway,delivery'],
            'table_number' => ['nullable', 'string', 'max:50'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'discount_id' => ['nullable', 'exists:discounts,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $user = $request->user();
        $store = $user->store;

        // Check idempotency
        if ($validated['idempotency_key'] ?? null) {
            $existingOrder = Order::where('idempotency_key', $validated['idempotency_key'])->first();
            if ($existingOrder) {
                return response()->json([
                    'success' => true,
                    'order' => $existingOrder->load('items'),
                    'message' => 'Order already exists',
                ]);
            }
        }

        // Get current shift
        $currentShift = Shift::getCurrentShift($user->id);
        if (!$currentShift) {
            return response()->json([
                'success' => false,
                'message' => 'Anda harus membuka shift terlebih dahulu.',
            ], 422);
        }

        // Validate stock availability for each item
        $stockErrors = [];
        foreach ($validated['items'] as $index => $item) {
            $product = Product::find($item['product_id']);
            if ($product && $product->track_stock) {
                if ($product->stock_quantity < $item['quantity']) {
                    $stockErrors[] = "Stok {$product->name} tidak mencukupi (tersedia: {$product->stock_quantity}, diminta: {$item['quantity']})";
                }
            }
        }

        if (!empty($stockErrors)) {
            return response()->json([
                'success' => false,
                'message' => implode('. ', $stockErrors),
                'errors' => ['stock' => $stockErrors],
            ], 422);
        }

        DB::beginTransaction();
        try {
            // Calculate totals
            $subtotal = 0;

            foreach ($validated['items'] as $item) {
                $itemSubtotal = ($item['unit_price'] * $item['quantity']) - ($item['discount_amount'] ?? 0);

                // Add modifier prices
                if (!empty($item['modifiers'])) {
                    foreach ($item['modifiers'] as $modifier) {
                        $itemSubtotal += $modifier['price'] * $item['quantity'];
                    }
                }

                $subtotal += $itemSubtotal;
            }

            // Calculate service charge if enabled
            $serviceCharge = 0;
            if ($store->settings['service_charge_enabled'] ?? false) {
                $serviceCharge = $subtotal * (($store->settings['service_charge_percentage'] ?? ($store->service_charge ?? 0)) / 100);
            }

            // Validate and apply discount/voucher
            $discountAmount = $validated['discount_amount'] ?? 0;
            $discountId = $validated['discount_id'] ?? null;

            if ($discountId) {
                $discount = Discount::where('id', $discountId)
                    ->where('store_id', $store->id)
                    ->where('is_active', true)
                    ->first();

                if ($discount) {
                    // Validate minimum order
                    if ($discount->min_order && $subtotal < $discount->min_order) {
                        return response()->json([
                            'success' => false,
                            'message' => "Minimum pembelian Rp " . number_format((float) $discount->min_order, 0, ',', '.') . " untuk menggunakan voucher ini.",
                        ], 422);
                    }

                    // Validate usage limit
                    if ($discount->usage_limit && $discount->usage_count >= $discount->usage_limit) {
                        return response()->json([
                            'success' => false,
                            'message' => "Voucher sudah mencapai batas penggunaan.",
                        ], 422);
                    }

                    // Validate date range
                    $now = now();
                    if ($discount->start_date && $now < $discount->start_date) {
                        return response()->json([
                            'success' => false,
                            'message' => "Voucher belum aktif.",
                        ], 422);
                    }
                    if ($discount->end_date && $now > $discount->end_date) {
                        return response()->json([
                            'success' => false,
                            'message' => "Voucher sudah kadaluarsa.",
                        ], 422);
                    }

                    // Calculate discount amount
                    if ($discount->type === 'percentage') {
                        $discountAmount = $subtotal * ($discount->value / 100);
                        if ($discount->max_discount) {
                            $discountAmount = min($discountAmount, $discount->max_discount);
                        }
                    } else {
                        $discountAmount = $discount->value;
                    }

                    // Increment usage count
                    $discount->increment('usage_count');
                }
            }

            // Calculate tax if enabled
            $taxAmount = 0;
            $taxEnabled = $store->settings['tax_enabled'] ?? false;
            $taxRate = $store->tax_rate ?? 0;

            if ($taxEnabled && $taxRate > 0) {
                // Calculate tax on subtotal after discount
                $taxableAmount = $subtotal - $discountAmount;
                $taxAmount = $taxableAmount * ($taxRate / 100);
            }

            // Calculate total
            $total = $subtotal - $discountAmount + $taxAmount + $serviceCharge;

            // Create order
            $order = Order::create([
                'store_id' => $store->id,
                'shift_id' => $currentShift->id,
                'user_id' => $user->id,
                'customer_id' => $validated['customer_id'] ?? null,
                'discount_id' => $discountId,
                'order_number' => $store->generateOrderNumber(),
                'order_type' => $validated['order_type'],
                'table_number' => $validated['table_number'] ?? null,
                'status' => 'pending',
                'payment_status' => 'unpaid',
                'subtotal' => $subtotal,
                'discount_amount' => $discountAmount,
                'tax_amount' => $taxAmount,
                'service_charge' => $serviceCharge,
                'total' => $total,
                'notes' => $validated['notes'] ?? null,
                'idempotency_key' => $validated['idempotency_key'] ?? null,
            ]);

            // Create order items
            foreach ($validated['items'] as $item) {
                $product = Product::find($item['product_id']);

                $itemSubtotal = ($item['unit_price'] * $item['quantity']) - ($item['discount_amount'] ?? 0);

                $orderItem = OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $item['product_id'],
                    'variant_id' => $item['variant_id'] ?? null,
                    'name' => $product->name,
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'discount_amount' => $item['discount_amount'] ?? 0,
                    'tax_amount' => 0,
                    'subtotal' => $itemSubtotal,
                    'notes' => $item['notes'] ?? null,
                ]);

                // Add modifiers
                if (!empty($item['modifiers'])) {
                    foreach ($item['modifiers'] as $modifier) {
                        OrderItemModifier::create([
                            'order_item_id' => $orderItem->id,
                            'modifier_option_id' => $modifier['modifier_option_id'],
                            'name' => $modifier['name'],
                            'price' => $modifier['price'],
                        ]);
                    }
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'order' => $order->load('items.modifiers'),
                'message' => 'Order berhasil dibuat.',
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat order: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Process payment
     */
    public function processPayment(Request $request, Order $order)
    {
        $validated = $request->validate([
            'payments' => ['required', 'array', 'min:1'],
            'payments.*.payment_method' => ['required', 'in:cash,card,transfer,qris,other'],
            'payments.*.amount' => ['required', 'numeric', 'min:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:255'],
            'payments.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();

        // Verify order belongs to user's store
        if ($order->store_id !== $user->store_id) {
            return response()->json([
                'success' => false,
                'message' => 'Order tidak ditemukan.',
            ], 404);
        }

        if ($order->payment_status === 'paid') {
            return response()->json([
                'success' => false,
                'message' => 'Order sudah dibayar.',
            ], 422);
        }

        DB::beginTransaction();
        try {
            $totalPaid = 0;

            foreach ($validated['payments'] as $paymentData) {
                Payment::create([
                    'order_id' => $order->id,
                    'user_id' => $user->id,
                    'payment_method' => $paymentData['payment_method'],
                    'amount' => $paymentData['amount'],
                    'reference' => $paymentData['reference'] ?? null,
                    'notes' => $paymentData['notes'] ?? null,
                ]);

                $totalPaid += $paymentData['amount'];
            }

            // Update order
            $order->markAsPaid($totalPaid);

            // Check if kitchen display is enabled
            // If enabled, set status to 'processing' so order appears in kitchen
            // If disabled, directly complete the order
            $kitchenEnabled = $user->store->settings['kitchen_display_enabled'] ?? false;

            if ($kitchenEnabled && in_array($order->order_type, ['dine_in', 'takeaway'])) {
                // Order needs to be prepared by kitchen
                $order->status = 'processing';
                $order->save();
            } else {
                // Direct completion (no kitchen involved, e.g. retail)
                $order->complete();
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'order' => $order->fresh()->load('items', 'payments'),
                'message' => 'Pembayaran berhasil.',
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Gagal memproses pembayaran: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get order details
     */
    public function getOrder(Request $request, Order $order)
    {
        $user = $request->user();

        if ($order->store_id !== $user->store_id) {
            return response()->json([
                'success' => false,
                'message' => 'Order tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'order' => $order->load('items.modifiers', 'payments', 'customer'),
        ]);
    }

    /**
     * Cancel/void order
     */
    public function cancelOrder(Request $request, Order $order)
    {
        $user = $request->user();

        if ($order->store_id !== $user->store_id) {
            return response()->json([
                'success' => false,
                'message' => 'Order tidak ditemukan.',
            ], 404);
        }

        if ($order->status === 'completed') {
            return response()->json([
                'success' => false,
                'message' => 'Order yang sudah selesai tidak bisa dibatalkan. Gunakan fitur refund.',
            ], 422);
        }

        // Rollback discount usage if order used a discount
        if ($order->discount_id && $order->discount) {
            $order->discount->decrement('usage_count');
        }

        $order->update([
            'status' => 'cancelled',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Order berhasil dibatalkan.',
        ]);
    }

    /**
     * Search products
     */
    public function searchProducts(Request $request)
    {
        $user = $request->user();
        $search = $request->get('q', '');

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
    public function searchCustomers(Request $request)
    {
        $user = $request->user();
        $search = $request->get('q', '');

        $customers = Customer::where('store_id', $user->store_id)
            ->search($search)
            ->limit(10)
            ->get(['id', 'name', 'phone', 'email']);

        return response()->json([
            'success' => true,
            'customers' => $customers,
        ]);
    }

    /**
     * Create quick customer
     */
    public function createCustomer(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $user = $request->user();

        $customer = Customer::create([
            'store_id' => $user->store_id,
            'name' => $validated['name'],
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'customer' => $customer,
        ]);
    }
}
