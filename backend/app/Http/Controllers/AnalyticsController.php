<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Customer;
use App\Models\User;
use App\Models\Category;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    /**
     * Advanced analytics dashboard
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $storeId = $user->store_id;

        // Revenue trend (last 12 months) - real data
        $revenueTrend = [];
        for ($i = 11; $i >= 0; $i--) {
            $date = now()->subMonths($i);
            $startOfMonth = $date->copy()->startOfMonth();
            $endOfMonth = $date->copy()->endOfMonth();

            $monthData = Order::where('store_id', $storeId)
                ->where('payment_status', 'paid')
                ->whereBetween('created_at', [$startOfMonth, $endOfMonth])
                ->selectRaw('COALESCE(SUM(total_amount), 0) as revenue, COUNT(*) as orders')
                ->first();

            $revenueTrend[] = [
                'month' => $date->format('M Y'),
                'revenue' => (float) ($monthData->revenue ?? 0),
                'orders' => (int) ($monthData->orders ?? 0),
            ];
        }

        // Top products - real data from order_items
        $topProducts = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('products', 'order_items.product_id', '=', 'products.id')
            ->where('orders.store_id', $storeId)
            ->where('orders.payment_status', 'paid')
            ->select(
                'products.name',
                DB::raw('SUM(order_items.quantity) as sold'),
                DB::raw('SUM(order_items.subtotal) as revenue')
            )
            ->groupBy('products.id', 'products.name')
            ->orderByDesc('sold')
            ->limit(5)
            ->get()
            ->map(fn($item) => [
                'name' => $item->name,
                'sold' => (int) $item->sold,
                'revenue' => (float) $item->revenue,
            ]);

        // Sales by hour - real data (today)
        $salesByHour = [];
        for ($h = 8; $h <= 22; $h++) {
            $hourData = Order::where('store_id', $storeId)
                ->where('payment_status', 'paid')
                ->whereDate('created_at', today())
                ->whereRaw('HOUR(created_at) = ?', [$h])
                ->selectRaw('COUNT(*) as orders, COALESCE(SUM(total_amount), 0) as revenue')
                ->first();

            $salesByHour[] = [
                'hour' => sprintf('%02d:00', $h),
                'orders' => (int) ($hourData->orders ?? 0),
                'revenue' => (float) ($hourData->revenue ?? 0),
            ];
        }

        // Sales by category - real data
        $salesByCategory = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('products', 'order_items.product_id', '=', 'products.id')
            ->leftJoin('categories', 'products.category_id', '=', 'categories.id')
            ->where('orders.store_id', $storeId)
            ->where('orders.payment_status', 'paid')
            ->select(
                DB::raw('COALESCE(categories.name, "Lainnya") as category'),
                DB::raw('SUM(order_items.subtotal) as revenue')
            )
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('revenue')
            ->get();

        $totalCategoryRevenue = $salesByCategory->sum('revenue');
        $salesByCategory = $salesByCategory->map(fn($item) => [
            'category' => $item->category,
            'revenue' => (float) $item->revenue,
            'percentage' => $totalCategoryRevenue > 0
                ? round(($item->revenue / $totalCategoryRevenue) * 100)
                : 0,
        ]);

        // Payment methods - real data
        $paymentMethods = Payment::whereHas('order', fn($q) => $q->where('store_id', $storeId))
            ->select(
                'method',
                DB::raw('COUNT(*) as count'),
                DB::raw('SUM(amount) as amount')
            )
            ->groupBy('method')
            ->orderByDesc('amount')
            ->get()
            ->map(fn($item) => [
                'method' => ucfirst($item->method),
                'count' => (int) $item->count,
                'amount' => (float) $item->amount,
            ]);

        // Customer insights - real data
        $thirtyDaysAgo = now()->subDays(30);
        $newCustomers = Customer::where('store_id', $storeId)
            ->where('created_at', '>=', $thirtyDaysAgo)
            ->count();

        $returningCustomers = DB::table('orders')
            ->where('store_id', $storeId)
            ->whereNotNull('customer_id')
            ->where('payment_status', 'paid')
            ->distinct('customer_id')
            ->count('customer_id');

        $avgOrderStats = Order::where('store_id', $storeId)
            ->where('payment_status', 'paid')
            ->selectRaw('AVG(total_amount) as avg_value')
            ->first();

        $avgOrdersPerCustomer = DB::table('orders')
            ->where('store_id', $storeId)
            ->whereNotNull('customer_id')
            ->where('payment_status', 'paid')
            ->select('customer_id', DB::raw('COUNT(*) as order_count'))
            ->groupBy('customer_id')
            ->get();

        $avgPerCustomer = $avgOrdersPerCustomer->count() > 0
            ? round($avgOrdersPerCustomer->avg('order_count'), 1)
            : 0;

        $customerInsights = [
            'new_customers' => $newCustomers,
            'returning_customers' => $returningCustomers,
            'avg_order_value' => (float) ($avgOrderStats->avg_value ?? 0),
            'avg_orders_per_customer' => $avgPerCustomer,
        ];

        // Employee performance - real data
        $employeePerformance = User::where('store_id', $storeId)
            ->whereHas('orders', fn($q) => $q->where('payment_status', 'paid'))
            ->withCount(['orders' => fn($q) => $q->where('payment_status', 'paid')])
            ->withSum(['orders' => fn($q) => $q->where('payment_status', 'paid')], 'total_amount')
            ->orderByDesc('orders_sum_total_amount')
            ->limit(10)
            ->get()
            ->map(fn($emp) => [
                'name' => $emp->name,
                'orders' => (int) $emp->orders_count,
                'revenue' => (float) ($emp->orders_sum_total_amount ?? 0),
            ]);

        return Inertia::render('Analytics/Index', [
            'revenueTrend' => $revenueTrend,
            'topProducts' => $topProducts,
            'salesByHour' => $salesByHour,
            'salesByCategory' => $salesByCategory,
            'paymentMethods' => $paymentMethods,
            'customerInsights' => $customerInsights,
            'employeePerformance' => $employeePerformance,
        ]);
    }
}
