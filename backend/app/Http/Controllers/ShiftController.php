<?php

namespace App\Http\Controllers;

use App\Models\CashDrawerLog;
use App\Models\Shift;
use Illuminate\Http\Request;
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

        $query = Shift::where('store_id', $user->store_id)
            ->with('user:id,name');

        // Filter by user if not admin/manager
        if (!$user->hasRole(['owner', 'manager'])) {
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

        $shifts = $query->orderBy('opened_at', 'desc')
            ->paginate(20)
            ->withQueryString();

        // Stats
        $stats = [
            'total_shifts' => Shift::where('store_id', $user->store_id)->count(),
            'active_shifts' => Shift::where('store_id', $user->store_id)->where('status', 'open')->count(),
            'total_sales_today' => Shift::where('store_id', $user->store_id)
                ->whereDate('opened_at', today())
                ->sum('total_sales'),
            'avg_sales_per_shift' => Shift::where('store_id', $user->store_id)
                ->where('status', 'closed')
                ->avg('total_sales') ?? 0,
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

        // Check if user already has open shift
        if ($user->hasOpenShift()) {
            return back()->with('error', 'Anda sudah memiliki shift yang sedang berjalan.');
        }

        $shift = Shift::create([
            'store_id' => $user->store_id,
            'user_id' => $user->id,
            'device_id' => $validated['device_id'] ?? null,
            'opened_at' => now(),
            'opening_cash' => $validated['opening_cash'],
            'status' => 'open',
        ]);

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
            return back()->with('error', 'Tidak ada shift yang sedang berjalan.');
        }

        $shift->close($validated['closing_cash'], $validated['notes'] ?? null);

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

        // Calculate current stats
        $stats = [
            'total_orders' => $shift->orders()->count(),
            'completed_orders' => $shift->orders()->completed()->count(),
            'total_sales' => $shift->orders()->completed()->sum('total'),
            'cash_sales' => $shift->orders()
                ->completed()
                ->whereHas('payments', fn($q) => $q->where('payment_method', 'cash'))
                ->with('payments')
                ->get()
                ->flatMap(fn($order) => $order->payments->where('payment_method', 'cash'))
                ->sum('amount'),
            'cash_in' => $shift->cashLogs()->where('type', 'cash_in')->sum('amount'),
            'cash_out' => $shift->cashLogs()->where('type', 'cash_out')->sum('amount'),
        ];

        $stats['expected_cash'] = $shift->opening_cash + $stats['cash_sales'] + $stats['cash_in'] - $stats['cash_out'];

        return response()->json([
            'success' => true,
            'shift' => $shift,
            'stats' => $stats,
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

        if (!$user->hasRole(['owner', 'manager']) && $shift->user_id !== $user->id) {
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
            'total_sales' => $shift->orders->where('status', 'completed')->sum('total'),
            'payment_breakdown' => [
                'cash' => 0,
                'card' => 0,
                'transfer' => 0,
                'qris' => 0,
                'other' => 0,
            ],
        ];

        foreach ($shift->orders->where('status', 'completed') as $order) {
            foreach ($order->payments as $payment) {
                $stats['payment_breakdown'][$payment->payment_method] += $payment->amount;
            }
        }

        return Inertia::render('Shifts/Show', [
            'shift' => $shift,
            'stats' => $stats,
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

        return response()->json([
            'success' => true,
            'cashLog' => $cashLog,
            'message' => $validated['type'] === 'cash_in' ? 'Kas masuk berhasil dicatat.' : 'Kas keluar berhasil dicatat.',
        ]);
    }
}
