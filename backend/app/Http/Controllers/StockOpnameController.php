<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class StockOpnameController extends Controller
{
    /**
     * Display stock opname page
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $storeId = $user->store_id;

        // Get products that track stock
        $products = Product::where('store_id', $storeId)
            ->where('track_stock', true)
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'stock_quantity', 'unit']);

        // Get recent stock opname history
        $history = StockLedger::whereHas('product', fn($q) => $q->where('store_id', $storeId))
            ->where('type', 'adjustment')
            ->with(['product:id,name', 'user:id,name'])
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get()
            ->map(fn($ledger) => [
                'id' => $ledger->id,
                'product_name' => $ledger->product?->name,
                'quantity' => $ledger->quantity,
                'notes' => $ledger->notes,
                'user_name' => $ledger->user?->name,
                'created_at' => $ledger->created_at->format('Y-m-d H:i'),
            ]);

        return Inertia::render('StockOpname/Index', [
            'products' => $products,
            'history' => $history,
        ]);
    }

    /**
     * Save stock opname
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.actual_quantity' => ['required', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();

        DB::beginTransaction();
        try {
            foreach ($validated['items'] as $item) {
                $product = Product::find($item['product_id']);

                // Verify product belongs to store
                if ($product->store_id !== $user->store_id) {
                    continue;
                }

                $difference = $item['actual_quantity'] - $product->stock_quantity;

                if ($difference !== 0) {
                    // Create stock ledger entry
                    StockLedger::create([
                        'product_id' => $product->id,
                        'type' => 'adjustment',
                        'quantity' => $difference,
                        'notes' => $validated['notes'] ?? 'Stock Opname',
                        'user_id' => $user->id,
                    ]);

                    // Update product stock
                    $product->update(['stock_quantity' => $item['actual_quantity']]);
                }
            }

            DB::commit();

            return back()->with('success', 'Stock opname berhasil disimpan.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal menyimpan stock opname: ' . $e->getMessage());
        }
    }
}
