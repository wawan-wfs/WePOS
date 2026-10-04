<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    /**
     * Display suppliers list
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $suppliers = Supplier::where('store_id', $user->store_id)
            ->orderBy('name')
            ->get();

        $suppliers = $suppliers->map(function ($s) {
            $s->status = $s->status ?: ($s->is_active ? 'active' : 'inactive');

            return $s;
        });

        $stats = [
            'total_suppliers' => $suppliers->count(),
            'active_suppliers' => $suppliers->where('status', 'active')->count(),
            'total_orders' => $suppliers->sum('total_orders'),
            'total_value' => $suppliers->sum('total_value'),
        ];

        return Inertia::render('Suppliers/Index', [
            'suppliers' => $suppliers,
            'stats' => $stats,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'contact_person' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email'],
            'address' => ['nullable', 'string'],
            'category' => ['nullable', 'string'],
        ]);

        $user = $request->user();

        Supplier::create([
            'store_id' => $user->store_id,
            ...$validated,
            'status' => 'active',
        ]);

        return back()->with('success', 'Supplier berhasil ditambahkan.');
    }

    public function update(Request $request, Supplier $supplier)
    {
        $user = $request->user();

        if ($supplier->store_id !== $user->store_id) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'contact_person' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email'],
            'address' => ['nullable', 'string'],
            'category' => ['nullable', 'string'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $supplier->update(array_filter($validated, fn ($v) => $v !== null));

        return back()->with('success', 'Supplier berhasil diperbarui.');
    }

    public function destroy(Request $request, Supplier $supplier)
    {
        abort_unless($supplier->store_id === $request->user()->store_id, 403);

        if ($supplier->purchaseOrders()->whereIn('status', ['pending', 'ordered', 'partial'])->exists()) {
            return back()->with('error', 'Supplier masih memiliki PO yang berjalan. Selesaikan atau batalkan PO terlebih dahulu.');
        }

        $supplier->delete();

        return back()->with('success', 'Supplier berhasil dihapus.');
    }
}
