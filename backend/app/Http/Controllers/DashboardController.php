<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $storeId = $user->store_id;

        // Today's stats - include all paid orders (completed, ready, processing)
        $paidStatuses = ['completed', 'ready', 'processing'];

        $revenueToday = Order::where('store_id', $storeId)
            ->whereDate('created_at', today())
            ->whereIn('status', $paidStatuses)
            ->where('payment_status', 'paid')
            ->sum('total');

        $transactionsToday = Order::where('store_id', $storeId)
            ->whereDate('created_at', today())
            ->whereIn('status', $paidStatuses)
            ->where('payment_status', 'paid')
            ->count();

        $avgOrderToday = Order::where('store_id', $storeId)
            ->whereDate('created_at', today())
            ->whereIn('status', $paidStatuses)
            ->where('payment_status', 'paid')
            ->avg('total') ?? 0;

        $customersToday = Order::where('store_id', $storeId)
            ->whereDate('created_at', today())
            ->whereIn('status', $paidStatuses)
            ->where('payment_status', 'paid')
            ->whereNotNull('customer_id')
            ->distinct('customer_id')
            ->count('customer_id');

        $stats = [
            'revenue_today' => $revenueToday,
            'transactions_today' => $transactionsToday,
            'avg_order_value' => $avgOrderToday,
            'customers_today' => $customersToday,
        ];

        // Recent orders
        $recentOrders = Order::where('store_id', $storeId)
            ->with(['customer:id,name', 'user:id,name'])
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(fn($order) => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'customer_name' => $order->customer?->name ?? 'Walk-in',
                'total' => $order->total,
                'status' => $order->status,
                'created_at' => $order->created_at->toISOString(),
            ]);

        // Top products - based on actual sales from order_items
        $topProducts = \DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('products', 'order_items.product_id', '=', 'products.id')
            ->where('orders.store_id', $storeId)
            ->where('orders.payment_status', 'paid')
            ->select(
                'products.id',
                'products.name',
                \DB::raw('SUM(order_items.quantity) as sold'),
                \DB::raw('SUM(order_items.subtotal) as revenue')
            )
            ->groupBy('products.id', 'products.name')
            ->orderByDesc('sold')
            ->limit(5)
            ->get()
            ->map(fn($item) => [
                'id' => $item->id,
                'name' => $item->name,
                'sold' => (int) $item->sold,
                'revenue' => (float) $item->revenue,
            ]);

        // Low stock alerts
        $lowStockAlerts = Product::where('store_id', $storeId)
            ->where('is_active', true)
            ->where('track_stock', true)
            ->whereRaw('stock_quantity <= low_stock_threshold')
            ->limit(5)
            ->get()
            ->map(fn($product) => [
                'id' => $product->id,
                'name' => $product->name,
                'stock' => $product->stock_quantity,
                'threshold' => $product->low_stock_threshold,
            ]);

        return Inertia::render('Dashboard', [
            'stats' => $stats,
            'recent_orders' => $recentOrders,
            'top_products' => $topProducts,
            'low_stock_alerts' => $lowStockAlerts,
        ]);
    }
}
