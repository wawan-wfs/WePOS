<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Order;
use App\Services\ActivityLogger;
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
        ];

        return Inertia::render('Customers/Index', [
            'customers' => $customers,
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

        // Get recent orders
        $recentOrders = Order::where('customer_id', $customer->id)
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        // Get purchase stats
        $purchaseStats = [
            'avg_order' => Order::where('customer_id', $customer->id)
                ->where('status', 'completed')
                ->avg('total') ?? 0,
            'last_visit' => Order::where('customer_id', $customer->id)
                ->orderBy('created_at', 'desc')
                ->first()?->created_at,
            'favorite_items' => \DB::table('order_items')
                ->join('orders', 'order_items.order_id', '=', 'orders.id')
                ->where('orders.customer_id', $customer->id)
                ->where('orders.payment_status', 'paid')
                ->where('orders.status', '!=', 'cancelled')
                ->select('order_items.name', \DB::raw('SUM(order_items.quantity) as qty'))
                ->groupBy('order_items.product_id', 'order_items.name')
                ->orderByDesc('qty')
                ->limit(5)
                ->get()
                ->map(fn ($r) => ['name' => $r->name, 'qty' => (int) $r->qty]),
        ];

        return Inertia::render('Customers/Show', [
            'customer' => $customer,
            'recentOrders' => $recentOrders,
            'purchaseStats' => $purchaseStats,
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

        $customer->delete();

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
            'points' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $customer->increment('loyalty_points', $validated['points']);

        ActivityLogger::log('customer', 'points_added', "Menambah {$validated['points']} poin untuk {$customer->name}", $customer, [
            'points' => (int) $validated['points'],
            'reason' => $validated['reason'] ?? null,
        ], $user);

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
            'points' => ['required', 'integer', 'min:1'],
        ]);

        if ($customer->loyalty_points < $validated['points']) {
            return back()->with('error', 'Poin tidak mencukupi.');
        }

        $customer->decrement('loyalty_points', $validated['points']);

        ActivityLogger::log('customer', 'points_redeemed', "Menukar {$validated['points']} poin milik {$customer->name}", $customer, [
            'points' => (int) $validated['points'],
        ], $user);

        return back()->with('success', "Berhasil menukar {$validated['points']} poin.");
    }
}
