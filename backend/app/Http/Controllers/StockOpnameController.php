<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockLedger;
use App\Services\ActivityLogger;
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
            ->get(['id', 'name', 'sku', 'stock_quantity', 'unit', 'cost_price']);

        // Get recent stock opname history
        $history = StockLedger::where('store_id',$storeId)->whereHas('product', fn($q) => $q->where('store_id', $storeId))
            ->whereIn('type', ['adjustment', 'opname'])
            ->with(['product:id,name,unit', 'user:id,name'])
            ->orderBy('created_at', 'desc')
            ->limit(30)
            ->get()
            ->map(fn($ledger) => [
                'id' => $ledger->id,
                'product_name' => $ledger->product?->name,
                'unit' => $ledger->product?->unit,
                'type' => $ledger->type,
                'quantity' => (int) $ledger->quantity,
                'notes' => $ledger->notes,
                'user_name' => $ledger->user?->name,
                'created_at' => $ledger->created_at->toISOString(),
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
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.actual_quantity' => ['required', 'integer', 'min:0','max:2147483647'],
            'items.*.expected_stock' => ['sometimes','integer','min:0','max:2147483647'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();

        $changed = 0;

        try {
            DB::transaction(function () use ($validated, $user, &$changed) {
                $current=\App\Services\PosWriteGuard::operator($user);
                if (!$current->checkPermissionTo('stock_opname','web')) throw new \App\Services\OrderException('Izin berubah.',403);
                // Stable lock ordering reduces deadlocks with checkout and PO receipt.
                $items = collect($validated['items'])->sortBy('product_id');
                foreach ($items as $item) {
                    $product = Product::where('store_id', $user->store_id)->lockForUpdate()->find($item['product_id']);

                    // Reject the whole count, rather than silently accepting partial results.
                    if (!$product || !$product->track_stock) {
                        throw new \App\Services\OrderException('Produk opname tidak valid.');
                    }

                    if (isset($item['expected_stock']) && (int)$item['expected_stock'] !== (int)$product->stock_quantity) {
                        throw new \App\Services\OrderException('Stok berubah sejak dihitung.',409);
                    }
                    $difference = (int) $item['actual_quantity'] - (int) $product->stock_quantity;
                    if ($difference === 0) {
                        continue;
                    }

                    $product->adjustStock(
                        $difference,
                        'opname',
                        $validated['notes'] ?? 'Stock Opname',
                        $user->id,
                        'stock_opname'
                    );
                    $changed++;
                }
            });
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Gagal menyimpan stock opname. Periksa produk dan ulangi setelah rekonsiliasi.');
        }

        if ($changed > 0) {
            ActivityLogger::log('stock', 'opname', "Stock opname: {$changed} produk disesuaikan", null, [
                'products' => $changed,
                'notes' => $validated['notes'] ?? null,
            ], $user);
        }

        return back()->with(
            'success',
            $changed > 0 ? "Stock opname tersimpan, {$changed} produk disesuaikan." : 'Tidak ada selisih stok — semua sesuai.'
        );
    }
}
