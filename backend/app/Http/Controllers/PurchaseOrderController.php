<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\Product;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseOrderController extends Controller
{
    /**
     * Display purchase orders
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $purchaseOrders = PurchaseOrder::where('store_id', $user->store_id)
            ->with(['supplier:id,name,phone', 'user:id,name', 'items.product:id,name,unit'])
            ->withCount('items')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn ($po) => [
                'id' => $po->id,
                'po_number' => $po->po_number,
                'supplier_id' => $po->supplier_id,
                'supplier_name' => $po->supplier?->name ?? '-',
                'supplier_phone' => $po->supplier?->phone,
                'created_by' => $po->user?->name,
                'status' => $po->status,
                'total' => (float) $po->total,
                'items_count' => $po->items_count,
                'order_date' => $po->order_date?->format('Y-m-d'),
                'expected_date' => $po->expected_date?->format('Y-m-d'),
                'received_date' => $po->received_date?->format('Y-m-d'),
                'is_overdue' => in_array($po->status, ['pending', 'ordered', 'partial'], true) && $po->expected_date && $po->expected_date->lt(today()),
                'notes' => $po->notes,
                'items' => $po->items->map(fn ($i) => [
                    'id' => $i->id,
                    'product_name' => $i->product?->name ?? '-',
                    'unit' => $i->product?->unit,
                    'quantity' => (int) $i->quantity,
                    'received_quantity' => (int) $i->received_quantity,
                    'unit_price' => (float) $i->unit_price,
                    'subtotal' => (float) $i->subtotal,
                ])->values(),
            ]);

        $stats = [
            'pending' => $purchaseOrders->where('status', 'pending')->count(),
            'ordered' => $purchaseOrders->whereIn('status', ['ordered', 'partial'])->count(),
            'received' => $purchaseOrders->where('status', 'received')->count(),
            'overdue' => $purchaseOrders->where('is_overdue', true)->count(),
            'total_value' => (float) $purchaseOrders->where('status', '!=', 'cancelled')->sum('total'),
            'open_value' => (float) $purchaseOrders->whereIn('status', ['pending', 'ordered', 'partial'])->sum('total'),
        ];

        // Restock suggestions: low / empty tracked products, sized to roughly three times the minimum
        $lowStock = Product::where('store_id', $user->store_id)
            ->where('track_stock', true)
            ->where('is_active', true)
            ->whereColumn('stock_quantity', '<=', 'low_stock_threshold')
            ->orderBy('stock_quantity')
            ->get(['id', 'name', 'unit', 'stock_quantity', 'low_stock_threshold', 'cost_price'])
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'unit' => $p->unit,
                'stock_quantity' => (int) $p->stock_quantity,
                'suggested_quantity' => max(1, ((int) $p->low_stock_threshold * 3) - (int) $p->stock_quantity),
                'cost_price' => (float) ($p->cost_price ?? 0),
            ]);

        $suppliers = Supplier::where('store_id', $user->store_id)
            ->active()
            ->orderBy('name')
            ->get(['id', 'name']);

        $products = Product::where('store_id', $user->store_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'unit', 'cost_price']);

        return Inertia::render('PurchaseOrders/Index', [
            'purchaseOrders' => $purchaseOrders,
            'suppliers' => $suppliers,
            'products' => $products,
            'lowStock' => $lowStock,
            'stats' => $stats,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'expected_date' => ['required', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
        ]);

        $user = $request->user();

        $supplierOk = Supplier::where('store_id', $user->store_id)->whereKey($validated['supplier_id'])->exists();
        $productIds = collect($validated['items'])->pluck('product_id')->unique();
        $productsOk = Product::where('store_id', $user->store_id)->whereIn('id', $productIds)->count() === $productIds->count();
        if (!$supplierOk || !$productsOk) {
            return back()->with('error', 'Supplier atau produk tidak valid.');
        }

        DB::beginTransaction();
        try {
            $po = PurchaseOrder::create([
                'store_id' => $user->store_id,
                'supplier_id' => $validated['supplier_id'],
                'user_id' => $user->id,
                'po_number' => PurchaseOrder::generatePoNumber($user->store_id),
                'order_date' => now(),
                'expected_date' => $validated['expected_date'],
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($validated['items'] as $item) {
                $po->items()->create([
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'subtotal' => $item['quantity'] * $item['unit_price'],
                ]);
            }

            $po->calculateTotal();

            DB::commit();

            ActivityLogger::log('purchase', 'created', "Membuat PO {$po->po_number}", $po, ['total' => (float) $po->total], $user);

            return back()->with('success', "Purchase Order {$po->po_number} berhasil dibuat.");
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal membuat Purchase Order: ' . $e->getMessage());
        }
    }

    public function updateStatus(Request $request, PurchaseOrder $po)
    {
        abort_unless($po->store_id === $request->user()->store_id, 403);

        $validated = $request->validate([
            'status' => ['required', 'in:pending,ordered,received,cancelled'],
        ]);

        if ($po->status === 'received') {
            return back()->with('error', 'PO yang sudah diterima tidak bisa diubah statusnya.');
        }

        // Receiving goes through receive() so stock + ledger are booked exactly once
        if ($validated['status'] === 'received') {
            return $this->receive($request, $po);
        }

        $po->update(['status' => $validated['status']]);

        ActivityLogger::log('purchase', 'status', "PO {$po->po_number} → {$validated['status']}", $po, [], $request->user());

        return back()->with('success', 'Status PO berhasil diperbarui.');
    }

    public function receive(Request $request, PurchaseOrder $po)
    {
        abort_unless($po->store_id === $request->user()->store_id, 403);

        if ($po->status === 'received') {
            return back()->with('error', 'PO ini sudah diterima sebelumnya.');
        }
        if ($po->status === 'cancelled') {
            return back()->with('error', 'PO yang dibatalkan tidak bisa diterima.');
        }

        $validated = $request->validate([
            'items' => ['nullable', 'array'],
            'items.*.id' => ['required_with:items', 'integer', 'min:1'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:0'],
        ]);

        $map = null;
        if (!empty($validated['items'])) {
            $map = [];
            foreach ($validated['items'] as $row) {
                $map[(int) $row['id']] = (int) $row['quantity'];
            }
            if (array_sum($map) <= 0) {
                return back()->with('error', 'Masukkan minimal 1 jumlah barang yang diterima.');
            }
        }

        $po->receiveItems($map, $request->user()->id);

        $label = $po->status === 'partial' ? 'Penerimaan sebagian' : 'Penerimaan penuh';
        ActivityLogger::log('purchase', 'received', "{$label} PO {$po->po_number}", $po, [
            'status' => $po->status,
            'total' => (float) $po->total,
        ], $request->user());

        $msg = $po->status === 'partial'
            ? "Penerimaan sebagian PO {$po->po_number} berhasil dicatat."
            : 'Barang berhasil diterima dan stok diperbarui.';

        return back()->with('success', $msg);
    }
}
