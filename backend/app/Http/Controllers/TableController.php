<?php

namespace App\Http\Controllers;

use App\Models\Table;
use App\Models\Order;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TableController extends Controller
{
    /**
     * Display table layout
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $tables = Table::where('store_id', $user->store_id)
            ->active()
            ->orderBy('name')
            ->get()
            ->map(fn($t) => [
                'id' => $t->id,
                'name' => $t->name,
                'capacity' => $t->capacity,
                'zone' => $t->zone,
                'status' => $t->status,
                'x' => $t->position_x,
                'y' => $t->position_y,
            ]);

        // Get active orders per table
        $activeOrders = Order::where('store_id', $user->store_id)
            ->whereNotNull('table_number')
            ->whereIn('status', ['pending', 'processing', 'ready'])
            ->select('id', 'order_number', 'table_number', 'total', 'status', 'created_at')
            ->with('items:id,order_id,name,quantity')
            ->get()
            ->groupBy('table_number');

        return Inertia::render('Tables/Index', [
            'tables' => $tables,
            'activeOrders' => $activeOrders,
        ]);
    }

    /**
     * Store a new table
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'capacity' => ['required', 'integer', 'min:1', 'max:20'],
            'zone' => ['nullable', 'string', 'max:50'],
        ]);

        $user = $request->user();

        Table::create([
            'store_id' => $user->store_id,
            ...$validated,
        ]);

        return back()->with('success', 'Meja berhasil ditambahkan.');
    }

    /**
     * Update table status
     */
    public function updateStatus(Request $request, Table $table)
    {
        $validated = $request->validate([
            'status' => ['required', 'in:available,occupied,reserved,cleaning'],
        ]);

        $table->update(['status' => $validated['status']]);

        return back()->with('success', 'Status meja diperbarui.');
    }

    /**
     * Delete a table
     */
    public function destroy(Table $table)
    {
        $table->delete();

        return back()->with('success', 'Meja berhasil dihapus.');
    }
}
