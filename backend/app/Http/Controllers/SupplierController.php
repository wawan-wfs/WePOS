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

        // Aggregates come straight from the purchase orders (the stored columns only refresh on receiving)
        $suppliers = Supplier::where('store_id', $user->store_id)
            ->withCount([
                'purchaseOrders as po_count' => fn ($q) => $q->where('status', '!=', 'cancelled'),
                'purchaseOrders as open_po_count' => fn ($q) => $q->whereIn('status', ['pending', 'ordered', 'partial']),
            ])
            ->withSum(['purchaseOrders as po_value' => fn ($q) => $q->where('status', 'received')], 'total')
            ->withMax('purchaseOrders as last_po_date', 'order_date')
            ->orderBy('name')
            ->get()
            ->map(function ($s) {
                $s->status = $s->status ?: ($s->is_active ? 'active' : 'inactive');
                $s->total_orders = (int) $s->po_count;
                $s->total_value = (float) ($s->po_value ?? 0);
                $s->last_order = $s->last_po_date;

                return $s;
            });

        $stats = [
            'total_suppliers' => $suppliers->count(),
            'active_suppliers' => $suppliers->where('status', 'active')->count(),
            'total_orders' => (int) $suppliers->sum('total_orders'),
            'total_value' => (float) $suppliers->sum('total_value'),
            'open_orders' => (int) $suppliers->sum('open_po_count'),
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

        try { \Illuminate\Support\Facades\DB::transaction(function()use($request,$supplier,$validated){
            $u=\App\Services\MasterDataIntegrity::lock($request->user(),'manage_inventory');
            $s=Supplier::where('store_id',$u->store_id)->whereKey($supplier->id)->lockForUpdate()->firstOrFail();
            if(($validated['status']??null)==='inactive'&&$s->purchaseOrders()->whereIn('status',['pending','ordered','partial'])->exists())throw new \App\Services\OrderException('Supplier memiliki PO berjalan.',409);
            $s->update(array_filter($validated,fn($v)=>$v!==null));
            if(!\App\Services\ActivityLogger::log('master_data','updated','Supplier diperbarui',$s,[],$u))throw new \App\Services\OrderException('Audit gagal.',503);
        },3); }catch(\App\Services\OrderException $e){return back()->with('error',$e->getMessage());}

        return back()->with('success', 'Supplier berhasil diperbarui.');
    }

    public function destroy(Request $request, Supplier $supplier)
    {
        abort_unless($supplier->store_id === $request->user()->store_id, 403);

        if ($supplier->purchaseOrders()->whereIn('status', ['pending', 'ordered', 'partial'])->exists()) {
            return back()->with('error', 'Supplier masih memiliki PO yang berjalan. Selesaikan atau batalkan PO terlebih dahulu.');
        }

        // A hard delete cascades into historical purchase orders. Archive instead.
        return \Illuminate\Support\Facades\DB::transaction(function()use($request,$supplier){
            $user=\App\Services\PosWriteGuard::operator($request->user());
            abort_unless($user->checkPermissionTo('manage_inventory','web'),403);
            $current=Supplier::where('store_id',$user->store_id)->whereKey($supplier->id)->lockForUpdate()->firstOrFail();
            if ($current->purchaseOrders()->whereIn('status',['pending','ordered','partial'])->exists()) {
                return back()->with('error','Supplier masih memiliki PO berjalan.');
            }
            $current->update(['status'=>'inactive']);
            return back()->with('success','Supplier diarsipkan; riwayat pembelian tetap tersedia.');
        },3);
    }
}
