<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\Order;
use App\Models\Payment;
use App\Support\Period;
use App\Support\SqlDate;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
        $storeId = (int) $request->user()->store_id;
        $period = Period::fromRequest($request);

        $stats = $this->summarizePeriod($storeId, $period->start, $period->end);
        $previous = $this->summarizePeriod($storeId, $period->previousStart, $period->previousEnd);
        $pnlAudit = $this->buildPnlAndAudit($storeId, $period, $stats);

        return Inertia::render('Reports/Index', [
            'stats' => $stats,
            'previous' => $previous,
            'topProducts' => $this->topSellingProducts($storeId, $period),
            'paymentBreakdown' => $this->paymentMethodBreakdown($storeId, $period),
            'dailyRevenue' => $this->dailyRevenueSeries($storeId, $period),
            'orderTypes' => $this->orderTypeBreakdown($storeId, $period),
            'channelBreakdown' => $pnlAudit['channelBreakdown'],
            'pnl' => $pnlAudit['pnl'],
            'audit' => $pnlAudit['audit'],
            'period' => $period->key,
            'range' => [
                'from' => $period->start->toDateString(),
                'to' => $period->end->toDateString(),
            ],
        ]);
    }

    /**
     * Multi-outlet consolidated sales & profit report across all stores accessible by this user.
     */
    public function consolidated(Request $request): Response
    {
        $user = $request->user();
        $period = Period::fromRequest($request, 'month');
        $stores = $user->accessibleStores();

        $outlets = $stores->map(function ($store) use ($period) {
            $rev = Order::withoutGlobalScope('store')
                ->where('store_id', $store->id)
                ->revenue()
                ->whereBetween('created_at', [$period->start, $period->end]);

            $revenue = (float) (clone $rev)->sum('total');
            $transactions = (int) (clone $rev)->count();
            $commissions = (float) (clone $rev)->sum('channel_commission');

            $cogs = (float) DB::table('order_items')
                ->join('orders', 'order_items.order_id', '=', 'orders.id')
                ->where('orders.store_id', $store->id)
                ->whereNull('orders.deleted_at')
                ->where('orders.payment_status', 'paid')
                ->where('orders.status', '!=', 'cancelled')
                ->whereBetween('orders.created_at', [$period->start, $period->end])
                ->selectRaw('COALESCE(SUM(order_items.cost_price * order_items.quantity), 0) as total_cogs')
                ->value('total_cogs');

            $expenses = (float) Expense::withoutGlobalScope('store')
                ->where('store_id', $store->id)
                ->whereRaw('DATE(date) BETWEEN ? AND ?', [$period->start->toDateString(), $period->end->toDateString()])
                ->sum('amount');

            $netProfit = $revenue - $cogs - $expenses - $commissions;

            return [
                'store_id' => $store->id,
                'name' => $store->name,
                'transactions' => $transactions,
                'revenue' => $revenue,
                'cogs' => $cogs,
                'commissions' => $commissions,
                'expenses' => $expenses,
                'net_profit' => $netProfit,
            ];
        })->values();

        $totals = [
            'transactions' => (int) $outlets->sum('transactions'),
            'revenue' => (float) $outlets->sum('revenue'),
            'cogs' => (float) $outlets->sum('cogs'),
            'commissions' => (float) $outlets->sum('commissions'),
            'expenses' => (float) $outlets->sum('expenses'),
            'net_profit' => (float) $outlets->sum('net_profit'),
        ];

        return Inertia::render('Reports/Consolidated', [
            'outlets' => $outlets,
            'totals' => $totals,
            'period' => $period->key,
            'range' => [
                'from' => $period->start->toDateString(),
                'to' => $period->end->toDateString(),
            ],
        ]);
    }

    /**
     * Summarize sales, transactions, sold items, and expenses for a date window.
     *
     * @return array{revenue: float, transactions: int, avg_order: float, items_sold: int, expenses: float, discounts: float}
     */
    private function summarizePeriod(int $storeId, CarbonInterface $start, CarbonInterface $end): array
    {
        $q = Order::where('store_id', $storeId)->revenue()->whereBetween('created_at', [$start, $end]);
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
            ->whereRaw('DATE(date) BETWEEN ? AND ?', [$start->toDateString(), $end->toDateString()])
            ->sum('amount');

        return [
            'revenue' => $revenue,
            'transactions' => $transactions,
            'avg_order' => $transactions > 0 ? $revenue / $transactions : 0.0,
            'items_sold' => $itemsSold,
            'expenses' => $expenses,
            'discounts' => (float) (clone $q)->sum('discount_amount'),
        ];
    }

    /**
     * Build Profit & Loss summary, delivery channel breakdown, and void/refund audit data.
     *
     * @param  array{revenue: float, expenses: float}  $stats
     * @return array{pnl: array<string, mixed>, audit: array<string, mixed>, channelBreakdown: Collection}
     */
    private function buildPnlAndAudit(int $storeId, Period $period, array $stats): array
    {
        $revOrders = Order::where('store_id', $storeId)->revenue()->whereBetween('created_at', [$period->start, $period->end]);
        $grossSales = (float) (clone $revOrders)->sum('subtotal');
        $discounts = (float) (clone $revOrders)->sum('discount_amount');
        $loyaltyDiscounts = (float) (clone $revOrders)->sum('loyalty_discount');
        $taxCollected = (float) (clone $revOrders)->sum('tax_amount');
        $serviceCollected = (float) (clone $revOrders)->sum('service_charge');
        $channelCommissions = (float) (clone $revOrders)->sum('channel_commission');
        $netSales = (float) $stats['revenue'];

        $cogs = (float) DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->where('orders.store_id', $storeId)
            ->whereNull('orders.deleted_at')
            ->where('orders.payment_status', 'paid')
            ->where('orders.status', '!=', 'cancelled')
            ->whereBetween('orders.created_at', [$period->start, $period->end])
            ->selectRaw('COALESCE(SUM(order_items.cost_price * order_items.quantity), 0) as total_cogs')
            ->value('total_cogs');

        $refundedQuery = Order::where('store_id', $storeId)
            ->where('payment_status', 'refunded')
            ->whereBetween('created_at', [$period->start, $period->end]);
        $refundCount = (clone $refundedQuery)->count();
        $refundTotal = (float) (clone $refundedQuery)->sum('total');

        $cancelledUnpaidQuery = Order::where('store_id', $storeId)
            ->where('status', 'cancelled')
            ->where('payment_status', '!=', 'refunded')
            ->whereBetween('created_at', [$period->start, $period->end]);
        $cancelledCount = (clone $cancelledUnpaidQuery)->count();
        $cancelledTotal = (float) (clone $cancelledUnpaidQuery)->sum('total');

        $grossProfit = $netSales - $cogs;
        $netProfit = $grossProfit - $stats['expenses'] - $channelCommissions;

        $pnl = [
            'gross_sales' => $grossSales,
            'discounts' => $discounts,
            'loyalty_discounts' => $loyaltyDiscounts,
            'refunds' => $refundTotal,
            'refund_count' => $refundCount,
            'net_sales' => $netSales,
            'cogs' => $cogs,
            'gross_profit' => $grossProfit,
            'gross_margin' => $netSales > 0 ? round(($grossProfit / $netSales) * 100, 1) : 0.0,
            'expenses' => (float) $stats['expenses'],
            'channel_commissions' => $channelCommissions,
            'net_profit' => $netProfit,
            'tax_collected' => $taxCollected,
            'service_charge_collected' => $serviceCollected,
        ];

        $channelBreakdown = Order::where('store_id', $storeId)
            ->revenue()
            ->whereBetween('created_at', [$period->start, $period->end])
            ->whereNotNull('sales_channel')
            ->select(
                'sales_channel',
                DB::raw('COUNT(*) as count'),
                DB::raw('SUM(total) as revenue'),
                DB::raw('SUM(channel_commission) as commission')
            )
            ->groupBy('sales_channel')
            ->get()
            ->map(fn ($r) => [
                'channel' => $r->sales_channel,
                'count' => (int) $r->count,
                'revenue' => (float) $r->revenue,
                'commission' => (float) $r->commission,
            ])
            ->values();

        $recentExceptions = Order::where('store_id', $storeId)
            ->where(fn ($q) => $q->where('payment_status', 'refunded')->orWhere('status', 'cancelled'))
            ->whereBetween('created_at', [$period->start, $period->end])
            ->with('user:id,name')
            ->latest()
            ->limit(10)
            ->get()
            ->map(function ($o) {
                /** @var Order $o */
                return [
                    'id' => $o->id,
                    'order_number' => $o->order_number,
                    'payment_status' => $o->payment_status,
                    'total' => (float) $o->total,
                    'cashier' => $o->user?->name ?? '-',
                    'reason' => $o->cancel_reason ?? '-',
                    'created_at' => $o->created_at?->toISOString(),
                ];
            })
            ->values();

        $audit = [
            'refund_count' => $refundCount,
            'refund_total' => $refundTotal,
            'cancelled_count' => $cancelledCount,
            'cancelled_total' => $cancelledTotal,
            'discounted_orders_count' => (clone $revOrders)->where('discount_amount', '>', 0)->count(),
            'recent_exceptions' => $recentExceptions,
        ];

        return [
            'pnl' => $pnl,
            'audit' => $audit,
            'channelBreakdown' => $channelBreakdown,
        ];
    }

    private function topSellingProducts(int $storeId, Period $period): Collection
    {
        return DB::table('order_items')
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
    }

    /**
     * @return array<string, float>
     */
    private function paymentMethodBreakdown(int $storeId, Period $period): array
    {
        return Payment::whereHas('order', fn ($q) => $q->where('store_id', $storeId)->revenue()->whereBetween('created_at', [$period->start, $period->end]))
            ->select('payment_method', DB::raw('SUM(amount) as total'))
            ->groupBy('payment_method')
            ->pluck('total', 'payment_method')
            ->map(fn ($v) => (float) $v)
            ->toArray();
    }

    /**
     * @return array<int, array{date: string, revenue: float, transactions: int}>
     */
    private function dailyRevenueSeries(int $storeId, Period $period): array
    {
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

        return $dailyRevenue;
    }

    private function orderTypeBreakdown(int $storeId, Period $period): Collection
    {
        return Order::where('store_id', $storeId)
            ->revenue()
            ->whereBetween('created_at', [$period->start, $period->end])
            ->select('order_type', DB::raw('COUNT(*) as count'), DB::raw('SUM(total) as revenue'))
            ->groupBy('order_type')
            ->get()
            ->map(fn ($r) => ['type' => $r->order_type, 'count' => (int) $r->count, 'revenue' => (float) $r->revenue]);
    }
}
