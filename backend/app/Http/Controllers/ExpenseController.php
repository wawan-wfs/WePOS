<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Support\SqlDate;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    /**
     * Display a listing of expenses
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $query = Expense::where('store_id', $user->store_id)
            ->with('user:id,name');

        // Filter by category
        if ($category = $request->get('category')) {
            $query->where('category', $category);
        }

        // Filter by date range
        if ($from = $request->get('from')) {
            $query->whereDate('date', '>=', $from);
        }
        if ($to = $request->get('to')) {
            $query->whereDate('date', '<=', $to);
        }

        // Search
        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                    ->orWhere('reference', 'like', "%{$search}%");
            });
        }

        $expenses = $query->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate(20)
            ->withQueryString();

        // Stats
        $store = fn () => Expense::where('store_id', $user->store_id);
        $monthStart = now()->startOfMonth();
        $monthTotal = (float) $store()->whereDate('date', '>=', $monthStart->toDateString())->whereDate('date', '<=', now()->toDateString())->sum('amount');
        $prevStart = $monthStart->copy()->subMonth();
        $prevEnd = $prevStart->copy()->setDay(min(now()->day, $prevStart->daysInMonth));
        $prevMonthTotal = (float) $store()->whereDate('date', '>=', $prevStart->toDateString())->whereDate('date', '<=', $prevEnd->toDateString())->sum('amount');

        $stats = [
            'total_today' => (float) $store()->whereDate('date', today())->sum('amount'),
            'total_month' => $monthTotal,
            'previous_month_to_date' => $prevMonthTotal,
            'count_month' => $store()->whereDate('date', '>=', $monthStart->toDateString())->whereDate('date', '<=', now()->toDateString())->count(),
        ];

        // Where the money went this month
        $breakdown = $store()
            ->whereDate('date', '>=', $monthStart->toDateString())->whereDate('date', '<=', now()->toDateString())
            ->selectRaw("COALESCE(NULLIF(category, ''), 'Lainnya') as category, SUM(amount) as total, COUNT(*) as count")
            ->groupBy('category')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($r) => ['category' => $r->category, 'total' => (float) $r->total, 'count' => (int) $r->count]);

        // Daily outflow for the last 14 days (zero-filled) for the sparkline
        $dailyRows = $store()
            ->where('date', '>=', today()->subDays(13)->toDateString())
            ->selectRaw(SqlDate::day('date').' as bucket, SUM(amount) as total')
            ->groupBy('bucket')
            ->pluck('total', 'bucket');
        $daily = collect(range(13, 0))->map(fn ($i) => (float) ($dailyRows[today()->subDays($i)->format('Y-m-d')] ?? 0))->values();

        // Categories for the filter / form (defaults + anything already used)
        $categories = collect(['Bahan Baku', 'Operasional', 'Gaji', 'Utilitas', 'Maintenance', 'Lainnya'])
            ->merge($store()->whereNotNull('category')->distinct()->pluck('category'))
            ->filter()
            ->unique()
            ->values();

        return Inertia::render('Expenses/Index', [
            'expenses' => $expenses,
            'stats' => $stats,
            'breakdown' => $breakdown,
            'daily' => $daily,
            'categories' => $categories,
            'filters' => [
                'search' => $request->get('search', ''),
                'category' => $request->get('category', ''),
                'from' => $request->get('from', ''),
                'to' => $request->get('to', ''),
            ],
        ]);
    }

    /**
     * Store a newly created expense
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0'],
            'category' => ['nullable', 'string', 'max:50'],
            'date' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();

        Expense::create([
            'store_id' => $user->store_id,
            'user_id' => $user->id,
            'shift_id' => $user->getCurrentShift()?->id,
            ...$validated,
        ]);

        return back()->with('success', 'Pengeluaran berhasil ditambahkan.');
    }

    /**
     * Update the specified expense
     */
    public function update(Request $request, Expense $expense)
    {
        $user = $request->user();

        if ($expense->store_id !== $user->store_id) {
            abort(403);
        }

        $validated = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0'],
            'category' => ['nullable', 'string', 'max:50'],
            'date' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $expense->update($validated);

        return back()->with('success', 'Pengeluaran berhasil diperbarui.');
    }

    /**
     * Remove the specified expense
     */
    public function destroy(Request $request, Expense $expense)
    {
        $user = $request->user();

        if ($expense->store_id !== $user->store_id) {
            abort(403);
        }

        $expense->delete();

        return back()->with('success', 'Pengeluaran berhasil dihapus.');
    }
}
