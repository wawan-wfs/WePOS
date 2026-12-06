<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Support\SqlDate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    /**
     * Advanced analytics dashboard (all numbers come from paid, non-voided orders).
     */
    public function index(Request $request): Response
    {
        $storeId = $request->user()->store_id;

        // ---- Revenue trend: last 12 months, zero-filled ----
        $from = now()->subMonths(11)->startOfMonth();
        $monthly = Order::where('store_id', $storeId)
            ->revenue()
            ->where('created_at', '>=', $from)
            ->selectRaw(SqlDate::month('created_at').' as bucket, SUM(total) as revenue, COUNT(*) as orders')
            ->groupBy('bucket')
            ->get()
            ->keyBy('bucket');

        $revenueTrend = [];
        for ($i = 11; $i >= 0; $i--) {
            $date = now()->subMonths($i)->startOfMonth();
            $row = $monthly->get($date->format('Y-m'));
            $revenueTrend[] = [
                'month' => $date->locale('id')->translatedFormat('M Y'),
                'revenue' => (float) ($row->revenue ?? 0),
                'orders' => (int) ($row->orders ?? 0),
            ];
        }

        // ---- Top products ----
        $topProducts = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->where('orders.store_id', $storeId)
            ->whereNull('orders.deleted_at')
            ->where('orders.payment_status', 'paid')
            ->where('orders.status', '!=', 'cancelled')
            ->select('order_items.name', DB::raw('SUM(order_items.quantity) as sold'), DB::raw('SUM(order_items.subtotal) as revenue'))
            ->groupBy('order_items.product_id', 'order_items.name')
            ->orderByDesc('sold')
            ->limit(5)
            ->get()
            ->map(fn ($item) => [
                'name' => $item->name,
                'sold' => (int) $item->sold,
                'revenue' => (float) $item->revenue,
            ]);

        // ---- Sales by hour over the last 30 days, 08:00–22:00 (today alone is too sparse early in the day) ----
        $window = today()->subDays(29);
        $hourly = Order::where('store_id', $storeId)
            ->revenue()
            ->where('created_at', '>=', $window)
            ->selectRaw(SqlDate::hour('created_at').' as h, COUNT(*) as orders, SUM(total) as revenue')
            ->groupBy('h')
            ->get()
            ->keyBy('h');

        $salesByHour = [];
        for ($h = 8; $h <= 22; $h++) {
            $row = $hourly->get($h);
            $salesByHour[] = [
                'hour' => sprintf('%02d:00', $h),
                'orders' => (int) ($row->orders ?? 0),
                'revenue' => (float) ($row->revenue ?? 0),
            ];
        }

        // ---- Weekday × hour heatmap (order counts, last 30 days). Rows 0 = Monday … 6 = Sunday ----
        $cells = Order::where('store_id', $storeId)
            ->revenue()
            ->where('created_at', '>=', $window)
            ->selectRaw(SqlDate::weekday('created_at').' as d, '.SqlDate::hour('created_at').' as h, COUNT(*) as orders')
            ->groupBy('d', 'h')
            ->get();

        $heatmap = array_fill(0, 7, array_fill(0, 15, 0));
        foreach ($cells as $cell) {
            $row = ((int) $cell->d + 6) % 7; // shift so Monday is first
            $col = (int) $cell->h - 8;
            if ($col >= 0 && $col < 15) {
                $heatmap[$row][$col] = (int) $cell->orders;
            }
        }

        // ---- Headline: last 30 days vs the 30 before ----
        $window30 = fn ($from, $to) => Order::where('store_id', $storeId)->revenue()->whereBetween('created_at', [$from, $to]);
        $cur = $window30($window, now());
        $prev = $window30($window->copy()->subDays(30), $window->copy()->subSecond());
        $headline = [
            'revenue' => (float) (clone $cur)->sum('total'),
            'orders' => (clone $cur)->count(),
            'previous_revenue' => (float) (clone $prev)->sum('total'),
            'previous_orders' => (clone $prev)->count(),
        ];

        // ---- Sales by category ----
        $categoryRows = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('products', 'order_items.product_id', '=', 'products.id')
            ->leftJoin('categories', 'products.category_id', '=', 'categories.id')
            ->where('orders.store_id', $storeId)
            ->whereNull('orders.deleted_at')
            ->where('orders.payment_status', 'paid')
            ->where('orders.status', '!=', 'cancelled')
            ->select(DB::raw("COALESCE(categories.name, 'Lainnya') as category"), DB::raw('SUM(order_items.subtotal) as revenue'))
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('revenue')
            ->get();

        $totalCategoryRevenue = (float) $categoryRows->sum('revenue');
        $salesByCategory = $categoryRows->map(fn ($item) => [
            'category' => $item->category,
            'revenue' => (float) $item->revenue,
            'percentage' => $totalCategoryRevenue > 0 ? round(($item->revenue / $totalCategoryRevenue) * 100) : 0,
        ]);

        // ---- Payment methods (excluding refunded/cancelled orders) ----
        $paymentMethods = Payment::whereHas('order', fn ($q) => $q->where('store_id', $storeId)->revenue())
            ->select('payment_method', DB::raw('COUNT(*) as count'), DB::raw('SUM(amount) as amount'))
            ->groupBy('payment_method')
            ->orderByDesc('amount')
            ->get()
            ->map(fn ($item) => [
                'method' => $item->payment_method,
                'count' => (int) $item->count,
                'amount' => (float) $item->amount,
            ]);

        // ---- Customer insights ----
        $newCustomers = Customer::where('store_id', $storeId)->where('created_at', '>=', now()->subDays(30))->count();

        $perCustomer = Order::where('store_id', $storeId)
            ->revenue()
            ->whereNotNull('customer_id')
            ->select('customer_id', DB::raw('COUNT(*) as order_count'))
            ->groupBy('customer_id')
            ->get();

        $customerInsights = [
            'new_customers' => $newCustomers,
            'returning_customers' => $perCustomer->where('order_count', '>', 1)->count(),
            'avg_order_value' => (float) (Order::where('store_id', $storeId)->revenue()->avg('total') ?? 0),
            'avg_orders_per_customer' => $perCustomer->count() > 0 ? round($perCustomer->avg('order_count'), 1) : 0,
        ];

        // ---- Employee performance ----
        $employeePerformance = User::where('store_id', $storeId)
            ->whereHas('orders', fn ($q) => $q->revenue())
            ->withCount(['orders' => fn ($q) => $q->revenue()])
            ->withSum(['orders' => fn ($q) => $q->revenue()], 'total')
            ->orderByDesc('orders_sum_total')
            ->limit(10)
            ->get()
            ->map(fn ($emp) => [
                'name' => $emp->name,
                'orders' => (int) $emp->orders_count,
                'revenue' => (float) ($emp->orders_sum_total ?? 0),
            ]);

        return Inertia::render('Analytics/Index', [
            'revenueTrend' => $revenueTrend,
            'topProducts' => $topProducts,
            'salesByHour' => $salesByHour,
            'heatmap' => $heatmap,
            'headline' => $headline,
            'salesByCategory' => $salesByCategory,
            'paymentMethods' => $paymentMethods,
            'customerInsights' => $customerInsights,
            'employeePerformance' => $employeePerformance,
        ]);
    }
}
