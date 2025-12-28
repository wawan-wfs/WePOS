<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockLedger;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    /**
     * Display inventory dashboard
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $storeId = $user->store_id;

        // Get products with stock info
        $products = Product::where('store_id', $storeId)
            ->where('track_stock', true)
            ->orderBy('stock_quantity', 'asc')
            ->get()
            ->map(fn($product) => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'stock_quantity' => $product->stock_quantity,
                'low_stock_threshold' => $product->low_stock_threshold,
                'unit' => $product->unit,
                'is_low_stock' => $product->stock_quantity <= $product->low_stock_threshold,
            ]);

        // Stats
        $totalProducts = Product::where('store_id', $storeId)->where('track_stock', true)->count();
        $lowStockCount = Product::where('store_id', $storeId)
            ->where('track_stock', true)
            ->whereColumn('stock_quantity', '<=', 'low_stock_threshold')
            ->count();
        $outOfStockCount = Product::where('store_id', $storeId)
            ->where('track_stock', true)
            ->where('stock_quantity', '<=', 0)
            ->count();
        $totalStockValue = Product::where('store_id', $storeId)
            ->where('track_stock', true)
            ->selectRaw('SUM(stock_quantity * COALESCE(cost_price, price)) as value')
            ->value('value') ?? 0;

        // Recent stock movements
        $recentMovements = StockLedger::whereHas('product', fn($q) => $q->where('store_id', $storeId))
            ->with(['product:id,name', 'user:id,name'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get()
            ->map(fn($ledger) => [
                'id' => $ledger->id,
                'product_name' => $ledger->product?->name,
                'type' => $ledger->type,
                'quantity' => $ledger->quantity,
                'notes' => $ledger->notes,
                'user_name' => $ledger->user?->name,
                'created_at' => $ledger->created_at->format('Y-m-d H:i'),
            ]);

        return Inertia::render('Inventory/Index', [
            'products' => $products,
            'stats' => [
                'total_products' => $totalProducts,
                'low_stock' => $lowStockCount,
                'out_of_stock' => $outOfStockCount,
                'total_value' => $totalStockValue,
            ],
            'recentMovements' => $recentMovements,
        ]);
    }
}
