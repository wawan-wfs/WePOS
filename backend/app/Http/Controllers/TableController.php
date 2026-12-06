<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Reservation;
use App\Models\Table;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TableController extends Controller
{
    /**
     * Display table layout.
     *
     * Effective status (computed, not stored):
     *   ready     → an order on the table is ready to be served
     *   occupied  → an unfinished order sits on the table (or staff marked it occupied)
     *   reserved  → a pending/confirmed reservation is starting within the next hour (or marked reserved)
     *   cleaning  → staff marked it as being cleaned
     *   available → none of the above
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        // Active orders per table name
        $activeOrders = Order::where('store_id', $user->store_id)
            ->whereNotNull('table_number')
            ->active()
            ->select('id', 'order_number', 'table_number', 'total', 'status', 'payment_status', 'created_at')
            ->with('items:id,order_id,name,quantity')
            ->get()
            ->groupBy('table_number');

        // Upcoming reservations (today, within the next hour) by table id
        $upcoming = Reservation::where('store_id', $user->store_id)
            ->whereDate('date', today())
            ->whereIn('status', ['pending', 'confirmed'])
            ->whereNotNull('table_id')
            ->get()
            ->filter(function (Reservation $r) {
                $start = $r->date->copy()->setTimeFromTimeString($r->time->format('H:i:s'));

                return now()->between($start->copy()->subHour(), $start->copy()->addHours($r->duration ?: 2));
            })
            ->keyBy('table_id');

        $tables = Table::where('store_id', $user->store_id)
            ->active()
            ->orderByRaw('COALESCE(position_y, 999999), COALESCE(position_x, 999999)')
            ->orderBy('name')
            ->get()
            ->map(function (Table $t) use ($activeOrders, $upcoming) {
                $orders = $activeOrders->get($t->name, collect());

                $status = match (true) {
                    $orders->contains('status', 'ready') => 'ready',
                    $orders->isNotEmpty() || $t->status === 'occupied' => 'occupied',
                    $upcoming->has($t->id) || $t->status === 'reserved' => 'reserved',
                    $t->status === 'cleaning' => 'cleaning',
                    default => 'available',
                };

                return [
                    'id' => $t->id,
                    'name' => $t->name,
                    'capacity' => $t->capacity,
                    'zone' => $t->zone ?: 'Indoor',
                    'status' => $status,
                    'stored_status' => $t->status,
                    'order_url' => $t->order_token ? url('/self-order/'.$t->order_token) : null,
                    'x' => $t->position_x,
                    'y' => $t->position_y,
                    'reservation' => $upcoming->has($t->id) ? [
                        'name' => $upcoming[$t->id]->customer_name,
                        'time' => $upcoming[$t->id]->time->format('H:i'),
                        'party_size' => $upcoming[$t->id]->party_size,
                    ] : null,
                ];
            });

        return Inertia::render('Tables/Index', [
            'tables' => $tables,
            'activeOrders' => $activeOrders,
            'canManage' => $user->can('manage_inventory'),
        ]);
    }

    /**
     * Store a new table
     */
    public function store(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'capacity' => ['required', 'integer', 'min:1', 'max:30'],
            'zone' => ['nullable', 'string', 'max:50'],
        ]);

        $exists = Table::where('store_id', $user->store_id)->where('name', $validated['name'])->exists();
        if ($exists) {
            return back()->withErrors(['name' => 'Nama meja sudah dipakai.']);
        }

        Table::create([
            'store_id' => $user->store_id,
            ...$validated,
        ]);

        return back()->with('success', 'Meja berhasil ditambahkan.');
    }

    /**
     * Update table status (manual states: available / reserved / cleaning / occupied)
     */
    public function updateStatus(Request $request, Table $table)
    {
        abort_unless($table->store_id === $request->user()->store_id, 403);

        $validated = $request->validate([
            'status' => ['required', 'in:available,occupied,reserved,cleaning'],
        ]);

        $table->update(['status' => $validated['status']]);

        return back()->with('success', "Status {$table->name} diperbarui.");
    }

    /**
     * Save floor-plan coordinates for tables in the current store.
     */
    public function savePositions(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'tables' => ['required', 'array', 'min:1', 'max:200'],
            'tables.*.id' => ['required', 'integer'],
            'tables.*.position_x' => ['required', 'integer', 'min:0', 'max:2000'],
            'tables.*.position_y' => ['required', 'integer', 'min:0', 'max:2000'],
        ]);

        foreach ($validated['tables'] as $row) {
            Table::where('store_id', $user->store_id)
                ->whereKey($row['id'])
                ->update([
                    'position_x' => $row['position_x'],
                    'position_y' => $row['position_y'],
                ]);
        }

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Posisi meja disimpan.']);
        }

        return back()->with('success', 'Posisi denah meja berhasil disimpan.');
    }

    /**
     * Delete a table
     */
    public function destroy(Request $request, Table $table)
    {
        abort_unless($table->store_id === $request->user()->store_id, 403);

        $busy = Order::where('store_id', $table->store_id)->active()->where('table_number', $table->name)->exists();
        if ($busy) {
            return back()->with('error', "{$table->name} masih memiliki order aktif.");
        }

        $table->delete();

        return back()->with('success', 'Meja berhasil dihapus.');
    }
}
