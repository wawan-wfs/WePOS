<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shift;
use App\Support\SqlDate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $storeId = $user->store_id;

        // Revenue = paid orders that haven't been voided/refunded (kitchen orders count as soon as they're paid)
        $revenueOn = fn ($date) => Order::where('store_id', $storeId)->revenue()->whereDate('created_at', $date);

        $today = $revenueOn(today());
        // Compare like with like: yesterday only up to this time of day
        $yesterday = $revenueOn(today()->subDay())->where('created_at', '<=', now()->subDay());

        $revenueToday = (float) (clone $today)->sum('total');
        $transactionsToday = (clone $today)->count();
        $customersToday = (clone $today)->whereNotNull('customer_id')->distinct()->count('customer_id');
        $avgToday = $transactionsToday > 0 ? $revenueToday / $transactionsToday : 0.0;

        $revenueYesterday = (float) (clone $yesterday)->sum('total');
        $transactionsYesterday = (clone $yesterday)->count();
        $customersYesterday = (clone $yesterday)->whereNotNull('customer_id')->distinct()->count('customer_id');
        $avgYesterday = $transactionsYesterday > 0 ? $revenueYesterday / $transactionsYesterday : 0.0;

        $stats = [
            'revenue_today' => $revenueToday,
            'transactions_today' => $transactionsToday,
            'avg_order_value' => $avgToday,
            'customers_today' => $customersToday,
        ];

        $previous = [
            'revenue' => $revenueYesterday,
            'transactions' => $transactionsYesterday,
            'avg_order_value' => $avgYesterday,
            'customers' => $customersYesterday,
        ];

        // Last 7 days (zero-filled) for the sparkline / area chart
        $weekRows = Order::where('store_id', $storeId)
            ->revenue()
            ->where('created_at', '>=', today()->subDays(6))
            ->selectRaw(SqlDate::day('created_at').' as bucket, SUM(total) as revenue, COUNT(*) as orders')
            ->groupBy('bucket')
            ->get()
            ->keyBy('bucket');

        $weekly = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = today()->subDays($i);
            $row = $weekRows->get($date->format('Y-m-d'));
            $weekly[] = [
                'date' => $date->format('Y-m-d'),
                'label' => $date->locale('id')->translatedFormat('D'),
                'revenue' => (float) ($row->revenue ?? 0),
                'orders' => (int) ($row->orders ?? 0),
            ];
        }

        // Today by hour
        $hourRows = Order::where('store_id', $storeId)
            ->revenue()
            ->whereDate('created_at', today())
            ->selectRaw(SqlDate::hour('created_at').' as h, SUM(total) as revenue, COUNT(*) as orders')
            ->groupBy('h')
            ->get()
            ->keyBy('h');

        $hourly = [];
        for ($h = 7; $h <= 22; $h++) {
            $row = $hourRows->get($h);
            $hourly[] = [
                'hour' => sprintf('%02d', $h),
                'revenue' => (float) ($row->revenue ?? 0),
                'orders' => (int) ($row->orders ?? 0),
            ];
        }

        // Payment methods taken today (Payment.amount is net of change)
        $paymentsToday = Payment::whereHas('order', fn ($q) => $q->where('store_id', $storeId)->revenue()->whereDate('created_at', today()))
            ->select('payment_method', DB::raw('SUM(amount) as total'), DB::raw('COUNT(*) as count'))
            ->groupBy('payment_method')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($p) => ['method' => $p->payment_method, 'total' => (float) $p->total, 'count' => (int) $p->count]);

        // Recent orders
        $recentOrders = Order::where('store_id', $storeId)
            ->with(['customer:id,name', 'user:id,name'])
            ->orderBy('created_at', 'desc')
            ->limit(8)
            ->get()
            ->map(fn ($order) => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'customer_name' => $order->customer?->name ?? 'Walk-in',
                'total' => (float) $order->total,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'order_type' => $order->order_type,
                'created_at' => $order->created_at->toISOString(),
            ]);

        // Top products today-or-all-time? → last 30 days keeps the list meaningful and fast
        $topProducts = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->where('orders.store_id', $storeId)
            ->whereNull('orders.deleted_at')
            ->where('orders.payment_status', 'paid')
            ->where('orders.status', '!=', 'cancelled')
            ->where('orders.created_at', '>=', today()->subDays(29))
            ->select(
                'order_items.product_id as id',
                'order_items.name',
                DB::raw('SUM(order_items.quantity) as sold'),
                DB::raw('SUM(order_items.subtotal) as revenue')
            )
            ->groupBy('order_items.product_id', 'order_items.name')
            ->orderByDesc('sold')
            ->limit(5)
            ->get()
            ->map(fn ($item) => [
                'id' => $item->id,
                'name' => $item->name,
                'sold' => (int) $item->sold,
                'revenue' => (float) $item->revenue,
            ]);

        // Low stock alerts
        $lowStockQuery = Product::where('store_id', $storeId)
            ->where('is_active', true)
            ->where('track_stock', true)
            ->whereColumn('stock_quantity', '<=', 'low_stock_threshold');

        $lowStockCount = (clone $lowStockQuery)->count();
        $lowStockAlerts = $lowStockQuery
            ->orderBy('stock_quantity')
            ->limit(5)
            ->get()
            ->map(fn ($product) => [
                'id' => $product->id,
                'name' => $product->name,
                'stock' => $product->stock_quantity,
                'threshold' => $product->low_stock_threshold,
                'unit' => $product->unit,
            ]);

        // Live operational snapshot
        $currentShift = Shift::getCurrentShift($user->id);
        $live = [
            'kitchen_queue' => Order::where('store_id', $storeId)->whereIn('status', ['pending', 'processing'])->count(),
            'ready_orders' => Order::where('store_id', $storeId)->where('status', 'ready')->count(),
            'unpaid_orders' => Order::where('store_id', $storeId)->where('status', 'pending')->where('payment_status', 'unpaid')->count(),
            'unread_notifications' => Notification::where('store_id', $storeId)->where('read', false)->count(),
            'low_stock' => $lowStockCount,
            'shift' => $currentShift ? [
                'id' => $currentShift->id,
                'opened_at' => $currentShift->opened_at->toISOString(),
                'opening_cash' => (float) $currentShift->opening_cash,
                'sales' => (float) $currentShift->orders()->revenue()->sum('total'),
                'orders' => $currentShift->orders()->revenue()->count(),
            ] : null,
        ];

        return Inertia::render('Dashboard', [
            'stats' => $stats,
            'previous' => $previous,
            'weekly' => $weekly,
            'hourly' => $hourly,
            'live' => $live,
            'payments_today' => $paymentsToday,
            'recent_orders' => $recentOrders,
            'top_products' => $topProducts,
            'low_stock_alerts' => $lowStockAlerts,
        ]);
    }
}
