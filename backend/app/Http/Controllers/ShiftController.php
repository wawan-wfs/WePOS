<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Models\Order;
use App\Models\Shift;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ShiftController extends Controller
{
    /**
     * Display a listing of shifts
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $canViewAll = $user->hasRole(['owner', 'manager']) || $user->can('view_all_shifts');

        $query = Shift::where('store_id', $user->store_id)
            ->with('user:id,name');

        // Filter by user if not allowed to view all shifts
        if (!$canViewAll) {
            $query->where('user_id', $user->id);
        }

        // Filter by status
        if ($status = $request->get('status')) {
            $query->where('status', $status);
        }

        // Filter by date range
        if ($from = $request->get('from')) {
            $query->whereDate('opened_at', '>=', $from);
        }
        if ($to = $request->get('to')) {
            $query->whereDate('opened_at', '<=', $to);
        }

        // total_sales is only persisted when a shift closes — compute live figures so open shifts aren't shown as zero
        $shifts = $query
            ->withSum(['orders as live_sales' => fn ($q) => $q->revenue()], 'total')
            ->withCount(['orders as live_transactions' => fn ($q) => $q->revenue()])
            ->orderBy('opened_at', 'desc')
            ->paginate(20)
            ->withQueryString()
            ->through(function (Shift $shift) {
                $shift->total_sales = (float) ($shift->live_sales ?? 0);
                $shift->total_transactions = (int) $shift->live_transactions;

                return $shift;
            });

        $storeShifts = fn () => Shift::where('store_id', $user->store_id)
            ->when(!$canViewAll, fn ($q) => $q->where('user_id', $user->id));
        $stats = [
            'total_shifts' => $storeShifts()->count(),
            'active_shifts' => $storeShifts()->where('status', 'open')->count(),
            'total_sales_today' => (float) Order::where('store_id', $user->store_id)
                ->when(!$canViewAll, fn ($q) => $q->where('user_id', $user->id))
                ->revenue()
                ->whereDate('created_at', today())
                ->sum('total'),
            'avg_sales_per_shift' => (float) ($storeShifts()->where('status', 'closed')->avg('total_sales') ?? 0),
            'cash_difference_30d' => (float) $storeShifts()->where('status', 'closed')->where('closed_at', '>=', now()->subDays(30))->sum('cash_difference'),
            'mismatched_30d' => $storeShifts()->where('status', 'closed')->where('closed_at', '>=', now()->subDays(30))->where('cash_difference', '!=', 0)->count(),
        ];

        return Inertia::render('Shifts/Index', [
            'shifts' => $shifts,
            'stats' => $stats,
            'filters' => [
                'status' => $request->get('status', ''),
                'from' => $request->get('from', ''),
                'to' => $request->get('to', ''),
            ],
        ]);
    }

    /**
     * Open a new shift
     */
    public function open(Request $request)
    {
        $validated = $request->validate([
            'opening_cash' => ['required', 'numeric', 'min:0'],
            'device_id' => ['nullable', 'string', 'max:100'],
        ]);

        $user = $request->user();

        $shift = DB::transaction(function () use ($user, $validated) {
            User::lockForUpdate()->findOrFail($user->id);
            if ($user->hasOpenShift()) {
                return null;
            }

            return Shift::create([
                'store_id' => $user->store_id,
                'user_id' => $user->id,
                'device_id' => $validated['device_id'] ?? null,
                'opened_at' => now(),
                'opening_cash' => $validated['opening_cash'],
                'status' => 'open',
            ]);
        });

        if (!$shift) {
            return response()->json([
                'success' => false,
                'message' => 'Anda sudah memiliki shift yang sedang berjalan.',
            ], 422);
        }

        ActivityLogger::log('shift', 'opened', "Membuka shift #{$shift->id}", $shift, [
            'opening_cash' => (float) $shift->opening_cash,
        ], $user);

        return response()->json([
            'success' => true,
            'shift' => $shift,
            'message' => 'Shift berhasil dibuka.',
        ]);
    }

    /**
     * Close current shift
     */
    public function close(Request $request)
    {
        $validated = $request->validate([
            'closing_cash' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $user = $request->user();
        $shift = $user->getCurrentShift();

        if (!$shift) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada shift yang sedang berjalan.',
            ], 422);
        }

        $shift->close($validated['closing_cash'], $validated['notes'] ?? null);

        ActivityLogger::log('shift', 'closed', "Menutup shift #{$shift->id}", $shift, [
            'expected_cash' => (float) $shift->expected_cash,
            'closing_cash' => (float) $shift->closing_cash,
            'difference' => (float) $shift->cash_difference,
            'total_sales' => (float) $shift->total_sales,
        ], $user);

        // Optional per-shift summary (Pengaturan → Notifikasi → Laporan shift)
        if (!empty($shift->store?->settings['notifications']['shift_report'])) {
            Notification::create([
                'store_id' => $shift->store_id,
                'type' => 'shift',
                'title' => 'Shift ditutup',
                'message' => sprintf(
                    '%s menutup shift #%d • penjualan Rp %s • selisih kas Rp %s',
                    $user->name,
                    $shift->id,
                    number_format((float) $shift->total_sales, 0, ',', '.'),
                    number_format((float) $shift->cash_difference, 0, ',', '.')
                ),
                'action_url' => "/shifts/{$shift->id}",
            ]);
        }

        if (abs((float) $shift->cash_difference) >= 1) {
            $diff = (float) $shift->cash_difference;
            Notification::create([
                'store_id' => $shift->store_id,
                'type' => 'shift',
                'title' => $diff < 0 ? 'Selisih kas kurang' : 'Selisih kas lebih',
                'message' => sprintf(
                    'Shift #%d (%s) ditutup dengan selisih %sRp %s.',
                    $shift->id,
                    $user->name,
                    $diff < 0 ? '-' : '+',
                    number_format(abs($diff), 0, ',', '.')
                ),
                'action_url' => "/shifts/{$shift->id}",
            ]);
        }

        return response()->json([
            'success' => true,
            'shift' => $shift->fresh(),
            'message' => 'Shift berhasil ditutup.',
        ]);
    }

    /**
     * Get current shift
     */
    public function current(Request $request)
    {
        $user = $request->user();
        $shift = $user->getCurrentShift();

        if (!$shift) {
            return response()->json([
                'success' => true,
                'shift' => null,
            ]);
        }

        // Load related data
        $shift->load('cashLogs.user:id,name');
        $blindClose = (bool) ($user->store?->settings['blind_shift_close'] ?? false);

        // Calculate current stats (revenue = paid & not voided/refunded)
        $stats = [
            'total_orders' => $shift->orders()->count(),
            'completed_orders' => $shift->orders()->completed()->count(),
            'total_sales' => $shift->orders()->revenue()->sum('total'),
            'cash_sales' => $blindClose ? null : $shift->cashSales(),
            'cash_in' => $shift->cashLogs()->where('type', 'cash_in')->sum('amount'),
            'cash_out' => $shift->cashLogs()->where('type', 'cash_out')->sum('amount'),
            'expected_cash' => $blindClose
                ? null
                : ($shift->opening_cash + $shift->cashSales() + $shift->cashLogs()->where('type', 'cash_in')->sum('amount') - $shift->cashLogs()->where('type', 'cash_out')->sum('amount')),
        ];

        return response()->json([
            'success' => true,
            'shift' => $shift,
            'stats' => $stats,
            'blind_close' => $blindClose,
        ]);
    }

    /**
     * Show shift details
     */
    public function show(Request $request, Shift $shift): Response
    {
        $user = $request->user();

        // Authorization check
        if ($shift->store_id !== $user->store_id) {
            abort(403);
        }

        if (!$user->hasRole(['owner', 'manager']) && !$user->can('view_all_shifts') && $shift->user_id !== $user->id) {
            abort(403);
        }

        $shift->load([
            'user:id,name',
            'cashLogs.user:id,name',
            'orders' => fn($q) => $q->with(['items', 'payments'])->orderBy('created_at', 'desc'),
        ]);

        // Calculate stats
        $stats = [
            'total_orders' => $shift->orders->count(),
            'completed_orders' => $shift->orders->where('status', 'completed')->count(),
            'cancelled_orders' => $shift->orders->where('status', 'cancelled')->count(),
            'total_sales' => $shift->orders->filter(fn ($o) => $o->payment_status === 'paid' && $o->status !== 'cancelled')->sum('total'),
            'payment_breakdown' => [
                'cash' => 0,
                'card' => 0,
                'transfer' => 0,
                'qris' => 0,
                'other' => 0,
            ],
        ];

        foreach ($shift->orders->filter(fn ($o) => $o->payment_status === 'paid' && $o->status !== 'cancelled') as $order) {
            foreach ($order->payments as $payment) {
                $stats['payment_breakdown'][$payment->payment_method] = ($stats['payment_breakdown'][$payment->payment_method] ?? 0) + (float) $payment->amount;
            }
        }

        // Cash drawer reconciliation, always computed live (an open shift has no stored expected_cash yet)
        $stats['cash_sales'] = $shift->cashSales();
        $stats['cash_in'] = (float) $shift->cashLogs->where('type', 'cash_in')->sum('amount');
        $stats['cash_out'] = (float) $shift->cashLogs->where('type', 'cash_out')->sum('amount');
        $stats['expected_cash'] = $shift->calculateExpectedCash();

        // Slim order list for the page; the full relation (items, payments) is not sent to the browser
        $orders = $shift->orders->map(fn ($o) => [
            'id' => $o->id,
            'order_number' => $o->order_number,
            'total' => (float) $o->total,
            'status' => $o->status,
            'payment_status' => $o->payment_status,
            'order_type' => $o->order_type,
            'methods' => $o->payments->pluck('payment_method')->unique()->values(),
            'created_at' => $o->created_at->toISOString(),
        ])->values();
        $shift->unsetRelation('orders');

        return Inertia::render('Shifts/Show', [
            'shift' => $shift,
            'stats' => $stats,
            'orders' => $orders,
        ]);
    }

    /**
     * Printable Z-Report summary for a shift.
     */
    public function report(Request $request, Shift $shift): Response
    {
        $user = $request->user();

        if ($shift->store_id !== $user->store_id) {
            abort(403);
        }
        if (!$user->hasRole(['owner', 'manager']) && !$user->can('view_all_shifts') && $shift->user_id !== $user->id) {
            abort(403);
        }

        $shift->load([
            'store',
            'user:id,name',
            'cashLogs.user:id,name',
            'orders' => fn ($q) => $q->with(['items.product.category:id,name', 'payments']),
        ]);

        $revenueOrders = $shift->orders->filter(fn ($o) => $o->payment_status === 'paid' && $o->status !== 'cancelled');
        $cancelledOrders = $shift->orders->where('status', 'cancelled');

        $paymentBreakdown = [
            'cash' => 0.0,
            'card' => 0.0,
            'transfer' => 0.0,
            'qris' => 0.0,
            'other' => 0.0,
        ];
        $categoryTotals = [];

        foreach ($revenueOrders as $order) {
            foreach ($order->payments as $payment) {
                $paymentBreakdown[$payment->payment_method] = ($paymentBreakdown[$payment->payment_method] ?? 0.0) + (float) $payment->amount;
            }
            foreach ($order->items as $item) {
                $cat = $item->product?->category?->name ?? 'Tanpa Kategori';
                if (!isset($categoryTotals[$cat])) {
                    $categoryTotals[$cat] = ['name' => $cat, 'qty' => 0, 'total' => 0.0];
                }
                $categoryTotals[$cat]['qty'] += (int) $item->quantity;
                $categoryTotals[$cat]['total'] += (float) $item->subtotal;
            }
        }

        usort($categoryTotals, fn ($a, $b) => $b['total'] <=> $a['total']);

        $cashIn = (float) $shift->cashLogs->where('type', 'cash_in')->sum('amount');
        $cashOut = (float) $shift->cashLogs->where('type', 'cash_out')->sum('amount');
        $expectedCash = $shift->status === 'closed' && $shift->expected_cash !== null
            ? (float) $shift->expected_cash
            : $shift->calculateExpectedCash();

        $summary = [
            'total_orders' => $shift->orders->count(),
            'paid_orders' => $revenueOrders->count(),
            'cancelled_orders' => $cancelledOrders->count(),
            'cancelled_amount' => (float) $cancelledOrders->sum('total'),
            'gross_sales' => (float) $revenueOrders->sum('subtotal'),
            'discount_total' => (float) $revenueOrders->sum('discount_amount') + (float) $revenueOrders->sum('loyalty_discount'),
            'tax_total' => (float) $revenueOrders->sum('tax_amount'),
            'service_charge_total' => (float) $revenueOrders->sum('service_charge'),
            'net_sales' => (float) $revenueOrders->sum('total'),
            'payment_breakdown' => $paymentBreakdown,
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'expected_cash' => $expectedCash,
            'closing_cash' => $shift->closing_cash !== null ? (float) $shift->closing_cash : null,
            'cash_difference' => $shift->cash_difference !== null ? (float) $shift->cash_difference : null,
            'categories' => $categoryTotals,
        ];

        $shiftData = $shift->toArray();
        unset($shiftData['orders'], $shiftData['store']);

        return Inertia::render('Shifts/Report', [
            'shift' => $shiftData,
            'store' => $shift->store,
            'summary' => $summary,
        ]);
    }

    /**
     * Add cash in/out
     */
    public function addCashLog(Request $request)
    {
        $validated = $request->validate([
            'type' => ['required', 'in:cash_in,cash_out'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();
        $shift = $user->getCurrentShift();

        if (!$shift) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada shift yang sedang berjalan.',
            ], 422);
        }

        $cashLog = $shift->addCashLog(
            $validated['type'],
            $validated['amount'],
            $validated['reason'],
            $validated['notes'] ?? null
        );

        ActivityLogger::log('shift', $validated['type'], ($validated['type'] === 'cash_in' ? 'Kas masuk' : 'Kas keluar').': '.$validated['reason'], $shift, [
            'amount' => (float) $validated['amount'],
        ], $user);

        return response()->json([
            'success' => true,
            'cashLog' => $cashLog,
            'message' => $validated['type'] === 'cash_in' ? 'Kas masuk berhasil dicatat.' : 'Kas keluar berhasil dicatat.',
        ]);
    }
}
