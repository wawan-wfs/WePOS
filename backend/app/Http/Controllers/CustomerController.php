<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Order;
use App\Services\ActivityLogger;
use App\Support\SqlDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    /**
     * Display a listing of customers
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $query = Customer::where('store_id', $user->store_id);

        // Search
        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        // Filter by loyalty tier
        if ($tier = $request->get('tier')) {
            $query->where(function ($q) use ($tier) {
                switch ($tier) {
                    case 'bronze':
                        $q->where('loyalty_points', '<', 1000);
                        break;
                    case 'silver':
                        $q->whereBetween('loyalty_points', [1000, 4999]);
                        break;
                    case 'gold':
                        $q->whereBetween('loyalty_points', [5000, 9999]);
                        break;
                    case 'platinum':
                        $q->where('loyalty_points', '>=', 10000);
                        break;
                }
            });
        }

        // Sort
        $sortBy = in_array($request->get('sort'), ['name', 'loyalty_points', 'total_spent', 'total_transactions', 'created_at'], true)
            ? $request->get('sort')
            : 'name';
        $sortDir = $request->get('dir') === 'desc' ? 'desc' : 'asc';
        $query->orderBy($sortBy, $sortDir);

        $customers = $query->paginate(20)->withQueryString();

        $points = Customer::where('store_id', $user->store_id)->pluck('loyalty_points');
        $tierCounts = [
            'bronze' => $points->filter(fn ($p) => $p < 1000)->count(),
            'silver' => $points->filter(fn ($p) => $p >= 1000 && $p < 5000)->count(),
            'gold' => $points->filter(fn ($p) => $p >= 5000 && $p < 10000)->count(),
            'platinum' => $points->filter(fn ($p) => $p >= 10000)->count(),
        ];

        // Stats
        $stats = [
            'total' => Customer::where('store_id', $user->store_id)->count(),
            'new_this_month' => Customer::where('store_id', $user->store_id)
                ->where('created_at', '>=', now()->startOfMonth())
                ->count(),
            'total_points' => Customer::where('store_id', $user->store_id)->sum('loyalty_points'),
            'top_spender' => Customer::where('store_id', $user->store_id)
                ->orderByDesc('total_spent')
                ->first()?->name ?? '-',
            'repeat_rate' => $points->count() > 0
                ? (int) round(Customer::where('store_id', $user->store_id)->where('total_transactions', '>', 1)->count() / $points->count() * 100)
                : 0,
        ];

        return Inertia::render('Customers/Index', [
            'customers' => $customers,
            'tierCounts' => $tierCounts,
            'stats' => $stats,
            'filters' => [
                'search' => $request->get('search', ''),
                'tier' => $request->get('tier', ''),
                'sort' => $sortBy,
                'dir' => $sortDir,
            ],
        ]);
    }

    /**
     * Store a newly created customer
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
            'birthday' => ['nullable', 'date'],
        ]);

        $user = $request->user();

        Customer::create([
            'store_id' => $user->store_id,
            ...$validated,
            'loyalty_points' => 0,
            'total_transactions' => 0,
            'total_spent' => 0,
        ]);

        return back()->with('success', 'Pelanggan berhasil ditambahkan.');
    }

    /**
     * Display customer details
     */
    public function show(Request $request, Customer $customer): Response
    {
        $user = $request->user();

        if ($customer->store_id !== $user->store_id) {
            abort(403);
        }

        $orders = fn () => Order::where('customer_id', $customer->id)->where('store_id', $user->store_id);

        $recentOrders = $orders()
            ->withCount('items')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get(['id', 'order_number', 'total', 'status', 'payment_status', 'order_type', 'created_at']);

        // Spend per month over the last 6 months (revenue orders only)
        $from = now()->subMonths(5)->startOfMonth();
        $spendRows = $orders()->revenue()->where('created_at', '>=', $from)
            ->selectRaw(SqlDate::month('created_at').' as bucket, SUM(total) as total, COUNT(*) as orders')
            ->groupBy('bucket')->get()->keyBy('bucket');
        $monthlySpend = collect(range(5, 0))->map(function ($i) use ($spendRows) {
            $d = now()->subMonths($i)->startOfMonth();
            $row = $spendRows->get($d->format('Y-m'));

            return [
                'label' => $d->locale('id')->translatedFormat('M'),
                'value' => (float) ($row->total ?? 0),
                'sub' => (int) ($row->orders ?? 0).' order',
            ];
        })->values();

        $purchaseStats = [
            'avg_order' => (float) ($orders()->revenue()->avg('total') ?? 0),
            'last_visit' => $orders()->revenue()->latest()->first()?->created_at,
            'first_visit' => $orders()->revenue()->oldest()->first()?->created_at,
            'favorite_items' => DB::table('order_items')
                ->join('orders', 'order_items.order_id', '=', 'orders.id')
                ->where('orders.customer_id', $customer->id)
                ->where('orders.payment_status', 'paid')
                ->where('orders.status', '!=', 'cancelled')
                ->select('order_items.name', DB::raw('SUM(order_items.quantity) as qty'))
                ->groupBy('order_items.product_id', 'order_items.name')
                ->orderByDesc('qty')
                ->limit(5)
                ->get()
                ->map(fn ($r) => ['name' => $r->name, 'qty' => (int) $r->qty]),
        ];

        // Manual points movements (add / redeem) from the activity trail
        $pointsLog = ActivityLog::where('store_id', $user->store_id)
            ->where('subject_type', 'Customer')
            ->where('subject_id', $customer->id)
            ->whereIn('action', ['points_added', 'points_redeemed'])
            ->latest()
            ->limit(8)
            ->get()
            ->map(fn ($l) => [
                'id' => $l->id,
                'action' => $l->action,
                'points' => (int) ($l->properties['points'] ?? 0),
                'reason' => $l->properties['reason'] ?? null,
                'created_at' => $l->created_at->toISOString(),
            ]);

        return Inertia::render('Customers/Show', [
            'customer' => $customer,
            'recentOrders' => $recentOrders,
            'purchaseStats' => $purchaseStats,
            'monthlySpend' => $monthlySpend,
            'pointsLog' => $pointsLog,
            'pointsPerRupiah' => (int) ($user->store?->settings['loyalty_idr_per_point'] ?? 1000),
        ]);
    }

    /**
     * Update the specified customer
     */
    public function update(Request $request, Customer $customer)
    {
        $user = $request->user();

        if ($customer->store_id !== $user->store_id) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
            'birthday' => ['nullable', 'date'],
        ]);

        $customer->update($validated);

        return back()->with('success', 'Pelanggan berhasil diperbarui.');
    }

    /**
     * Remove the specified customer
     */
    public function destroy(Request $request, Customer $customer)
    {
        $user = $request->user();

        if ($customer->store_id !== $user->store_id) {
            abort(403);
        }

        try { DB::transaction(function()use($request,$customer){
            $u=\App\Services\MasterDataIntegrity::lock($request->user(),'manage_customers');
            $c=Customer::where('store_id',$u->store_id)->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            \App\Services\MasterDataIntegrity::customerArchive($u,$c);$c->delete();
            if(!ActivityLogger::log('customer','archived','Pelanggan diarsipkan',$c,[],$u))throw new \App\Services\OrderException('Audit gagal.',503);
        },3); } catch(\App\Services\OrderException $e){return back()->with('error',$e->getMessage());}

        return redirect()->route('customers.index')
            ->with('success', 'Pelanggan berhasil dihapus.');
    }

    /**
     * Add loyalty points
     */
    public function addPoints(Request $request, Customer $customer)
    {
        $user = $request->user();

        if ($customer->store_id !== $user->store_id) {
            abort(403);
        }

        $validated = $request->validate([
            'points' => ['required', 'integer', 'min:1','max:1000000'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try { DB::transaction(function()use($request,$customer,$validated){
        $user=\App\Services\MasterDataIntegrity::lock($request->user(),'manage_customers');
        $customer=Customer::where('store_id',$user->store_id)->whereKey($customer->id)->lockForUpdate()->firstOrFail();
        if((int)$customer->loyalty_points>2147483647-(int)$validated['points'])throw new \App\Services\OrderException('Batas poin tercapai.',409);
        $customer->increment('loyalty_points', $validated['points']);

        if(!ActivityLogger::log('customer', 'points_added', "Menambah {$validated['points']} poin untuk {$customer->name}", $customer, [
            'points' => (int) $validated['points'],
            'reason' => $validated['reason'] ?? null,
        ], $user))throw new \App\Services\OrderException('Audit gagal.',503);
        },3); }catch(\App\Services\OrderException $e){return back()->with('error',$e->getMessage());}

        return back()->with('success', "Berhasil menambah {$validated['points']} poin.");
    }

    /**
     * Redeem loyalty points
     */
    public function redeemPoints(Request $request, Customer $customer)
    {
        $user = $request->user();

        if ($customer->store_id !== $user->store_id) {
            abort(403);
        }

        $validated = $request->validate([
            'points' => ['required', 'integer', 'min:1','max:1000000'],
        ]);

        try { DB::transaction(function()use($request,$customer,$validated){
        $user=\App\Services\MasterDataIntegrity::lock($request->user(),'manage_customers');
        $customer=Customer::where('store_id',$user->store_id)->whereKey($customer->id)->lockForUpdate()->firstOrFail();
        if(!$customer->redeemPoints((int)$validated['points']))throw new \App\Services\OrderException('Poin tidak mencukupi.',409);

        if(!ActivityLogger::log('customer', 'points_redeemed', "Menukar {$validated['points']} poin milik {$customer->name}", $customer, [
            'points' => (int) $validated['points'],
        ], $user))throw new \App\Services\OrderException('Audit gagal.',503);
        },3); }catch(\App\Services\OrderException $e){return back()->with('error',$e->getMessage());}

        return back()->with('success', "Berhasil menukar {$validated['points']} poin.");
    }
}
