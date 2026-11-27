<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\Order;
use App\Models\Payment;
use App\Support\Period;
use App\Support\SqlDate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    /**
     * Sales report. Revenue = paid orders that were not voided/refunded.
     */
    public function index(Request $request): Response
    {
        $storeId = $request->user()->store_id;
        $period = Period::fromRequest($request);

        $base = fn ($start, $end) => Order::where('store_id', $storeId)->revenue()->whereBetween('created_at', [$start, $end]);

        $summary = function ($start, $end) use ($base, $storeId) {
            $q = $base($start, $end);
            $revenue = (float) (clone $q)->sum('total');
            $transactions = (clone $q)->count();
            $itemsSold = (int) DB::table('order_items')
                ->join('orders', 'order_items.order_id', '=', 'orders.id')
                ->where('orders.store_id', $storeId)
                ->whereNull('orders.deleted_at')
                ->where('orders.payment_status', 'paid')
                ->where('orders.status', '!=', 'cancelled')
                ->whereBetween('orders.created_at', [$start, $end])
                ->sum('order_items.quantity');

            $expenses = (float) Expense::where('store_id', $storeId)
                ->whereDate('date', '>=', $start->toDateString())
                ->whereDate('date', '<=', $end->toDateString())
                ->sum('amount');

            return [
                'revenue' => $revenue,
                'transactions' => $transactions,
                'avg_order' => $transactions > 0 ? $revenue / $transactions : 0.0,
                'items_sold' => $itemsSold,
                'expenses' => $expenses,
                'discounts' => (float) (clone $q)->sum('discount_amount'),
            ];
        };

        $stats = $summary($period->start, $period->end);
        $previous = $summary($period->previousStart, $period->previousEnd);

        // Top selling products (revenue includes modifiers)
        $topProducts = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->where('orders.store_id', $storeId)
                ->whereNull('orders.deleted_at')
            ->where('orders.payment_status', 'paid')
            ->where('orders.status', '!=', 'cancelled')
            ->whereBetween('orders.created_at', [$period->start, $period->end])
            ->select(
                'order_items.product_id as id',
                'order_items.name',
                DB::raw('SUM(order_items.quantity) as sold'),
                DB::raw('SUM(order_items.subtotal) as revenue')
            )
            ->groupBy('order_items.product_id', 'order_items.name')
            ->orderByDesc('sold')
            ->limit(10)
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sold' => (int) $p->sold,
                'revenue' => (float) $p->revenue,
            ]);

        // Payment breakdown — Payment.amount is already net of change
        $paymentBreakdown = Payment::whereHas('order', fn ($q) => $q->where('store_id', $storeId)->revenue()->whereBetween('created_at', [$period->start, $period->end]))
            ->select('payment_method', DB::raw('SUM(amount) as total'))
            ->groupBy('payment_method')
            ->pluck('total', 'payment_method')
            ->map(fn ($v) => (float) $v)
            ->toArray();

        // Daily revenue, zero-filled across the window (cap the chart at 62 buckets)
        $rows = Order::where('store_id', $storeId)
            ->revenue()
            ->whereBetween('created_at', [$period->start, $period->end])
            ->selectRaw(SqlDate::day('created_at').' as bucket, SUM(total) as revenue, COUNT(*) as transactions')
            ->groupBy('bucket')
            ->get()
            ->keyBy('bucket');

        $dailyRevenue = [];
        $cursor = $period->start->copy()->startOfDay();
        $guard = 0;
        while ($cursor->lte($period->end) && $guard++ < 400) {
            $key = $cursor->format('Y-m-d');
            $row = $rows->get($key);
            $dailyRevenue[] = [
                'date' => $key,
                'revenue' => (float) ($row->revenue ?? 0),
                'transactions' => (int) ($row->transactions ?? 0),
            ];
            $cursor->addDay();
        }

        // Order type split
        $orderTypes = Order::where('store_id', $storeId)
            ->revenue()
            ->whereBetween('created_at', [$period->start, $period->end])
            ->select('order_type', DB::raw('COUNT(*) as count'), DB::raw('SUM(total) as revenue'))
            ->groupBy('order_type')
            ->get()
            ->map(fn ($r) => ['type' => $r->order_type, 'count' => (int) $r->count, 'revenue' => (float) $r->revenue]);

        return Inertia::render('Reports/Index', [
            'stats' => $stats,
            'previous' => $previous,
            'topProducts' => $topProducts,
            'paymentBreakdown' => $paymentBreakdown,
            'dailyRevenue' => $dailyRevenue,
            'orderTypes' => $orderTypes,
            'period' => $period->key,
            'range' => [
                'from' => $period->start->toDateString(),
                'to' => $period->end->toDateString(),
            ],
        ]);
    }
}
