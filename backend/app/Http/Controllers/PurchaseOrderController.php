<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\Product;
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
            ->with(['supplier:id,name', 'user:id,name'])
            ->withCount('items')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn($po) => [
                'id' => $po->id,
                'po_number' => $po->po_number,
                'supplier_id' => $po->supplier_id,
                'supplier_name' => $po->supplier?->name ?? '-',
                'status' => $po->status,
                'total' => $po->total,
                'items_count' => $po->items_count,
                'order_date' => $po->order_date->format('Y-m-d'),
                'expected_date' => $po->expected_date?->format('Y-m-d'),
                'received_date' => $po->received_date?->format('Y-m-d'),
                'notes' => $po->notes,
            ]);

        $stats = [
            'pending' => $purchaseOrders->where('status', 'pending')->count(),
            'ordered' => $purchaseOrders->where('status', 'ordered')->count(),
            'received' => $purchaseOrders->where('status', 'received')->count(),
            'total_value' => $purchaseOrders->sum('total'),
        ];

        $suppliers = Supplier::where('store_id', $user->store_id)
            ->active()
            ->get(['id', 'name']);

        $products = Product::where('store_id', $user->store_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'cost_price']);

        return Inertia::render('PurchaseOrders/Index', [
            'purchaseOrders' => $purchaseOrders,
            'suppliers' => $suppliers,
            'products' => $products,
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

            return back()->with('success', 'Purchase Order berhasil dibuat.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal membuat Purchase Order: ' . $e->getMessage());
        }
    }

    public function updateStatus(Request $request, PurchaseOrder $po)
    {
        $validated = $request->validate([
            'status' => ['required', 'in:pending,ordered,received,cancelled'],
        ]);

        $po->update(['status' => $validated['status']]);

        return back()->with('success', 'Status PO berhasil diperbarui.');
    }

    public function receive(Request $request, PurchaseOrder $po)
    {
        $po->markReceived();

        return back()->with('success', 'Barang berhasil diterima dan stok diperbarui.');
    }
}
