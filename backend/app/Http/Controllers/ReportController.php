<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    /**
     * Display reports dashboard
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $storeId = $user->store_id;

        // Date range
        $period = $request->get('period', 'today');
        $startDate = match ($period) {
            'today' => today(),
            'week' => now()->startOfWeek(),
            'month' => now()->startOfMonth(),
            'year' => now()->startOfYear(),
            default => today(),
        };
        $endDate = now();

        // Revenue stats
        $stats = [
            'revenue' => Order::where('store_id', $storeId)
                ->where('status', 'completed')
                ->whereBetween('created_at', [$startDate, $endDate])
                ->sum('total'),
            'transactions' => Order::where('store_id', $storeId)
                ->where('status', 'completed')
                ->whereBetween('created_at', [$startDate, $endDate])
                ->count(),
            'avg_order' => Order::where('store_id', $storeId)
                ->where('status', 'completed')
                ->whereBetween('created_at', [$startDate, $endDate])
                ->avg('total') ?? 0,
            'items_sold' => Order::where('store_id', $storeId)
                ->where('status', 'completed')
                ->whereBetween('created_at', [$startDate, $endDate])
                ->withSum('items', 'quantity')
                ->get()
                ->sum('items_sum_quantity'),
        ];

        // Top selling products
        $topProducts = Product::where('store_id', $storeId)
            ->withCount([
                'orderItems as total_sold' => function ($query) use ($startDate, $endDate) {
                    $query->select(DB::raw('COALESCE(SUM(quantity), 0)'))
                        ->whereHas('order', fn($q) => $q->where('status', 'completed')
                            ->whereBetween('created_at', [$startDate, $endDate]));
                }
            ])
            ->withSum([
                'orderItems as total_revenue' => function ($query) use ($startDate, $endDate) {
                    $query->whereHas('order', fn($q) => $q->where('status', 'completed')
                        ->whereBetween('created_at', [$startDate, $endDate]));
                }
            ], 'subtotal')
            ->orderByDesc('total_sold')
            ->limit(10)
            ->get()
            ->map(fn($product) => [
                'id' => $product->id,
                'name' => $product->name,
                'sold' => $product->total_sold ?? 0,
                'revenue' => $product->total_revenue ?? 0,
            ]);

        // Payment breakdown
        $paymentBreakdown = Order::where('store_id', $storeId)
            ->where('status', 'completed')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->with('payments')
            ->get()
            ->flatMap(fn($order) => $order->payments)
            ->groupBy('payment_method')
            ->map(fn($payments) => $payments->sum('amount'))
            ->toArray();

        // Daily revenue chart data
        $dailyRevenue = Order::where('store_id', $storeId)
            ->where('status', 'completed')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->select(
                DB::raw('DATE(created_at) as date'),
                DB::raw('SUM(total) as revenue'),
                DB::raw('COUNT(*) as transactions')
            )
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->map(fn($row) => [
                'date' => $row->date,
                'revenue' => floatval($row->revenue),
                'transactions' => intval($row->transactions),
            ]);

        return Inertia::render('Reports/Index', [
            'stats' => $stats,
            'topProducts' => $topProducts,
            'paymentBreakdown' => $paymentBreakdown,
            'dailyRevenue' => $dailyRevenue,
            'period' => $period,
        ]);
    }
}
