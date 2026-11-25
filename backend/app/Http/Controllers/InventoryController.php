<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    /**
     * Inventory overview: stock levels with sales velocity, valuation and the latest movements.
     */
    public function index(Request $request): Response
    {
        $storeId = $request->user()->store_id;

        // Units sold per product in the last 7 days (revenue orders only) → "days of cover"
        $sold7 = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->where('orders.store_id', $storeId)
            ->whereNull('orders.deleted_at')
            ->where('orders.payment_status', 'paid')
            ->where('orders.status', '!=', 'cancelled')
            ->where('orders.created_at', '>=', today()->subDays(6))
            ->groupBy('order_items.product_id')
            ->select('order_items.product_id', DB::raw('SUM(order_items.quantity) as qty'))
            ->pluck('qty', 'product_id');

        $tracked = Product::where('store_id', $storeId)
            ->where('track_stock', true)
            ->with('category:id,name')
            ->orderBy('stock_quantity')
            ->orderBy('name')
            ->get();

        $products = $tracked->map(function (Product $p) use ($sold7) {
            $stock = (int) $p->stock_quantity;
            $threshold = (int) $p->low_stock_threshold;
            $perDay = ((int) ($sold7[$p->id] ?? 0)) / 7;

            return [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'category' => $p->category?->name,
                'image' => $p->image,
                'stock_quantity' => $stock,
                'stock_mode' => $p->stock_mode,
                'low_stock_threshold' => $threshold,
                'unit' => $p->unit,
                'cost_price' => $p->stock_mode==='variant'?null:(float) ($p->cost_price ?? 0),
                'price' => (float) $p->price,
                'status' => $stock <= 0 ? 'out' : ($stock <= $threshold ? 'low' : 'ok'),
                'sold_7d' => (int) ($sold7[$p->id] ?? 0),
                // null when nothing sold recently (no meaningful estimate)
                'days_left' => $perDay > 0 ? round($stock / $perDay, 1) : null,
            ];
        })->values();

        $stats = [
            'total_products' => $products->count(),
            'low_stock' => $products->where('status', 'low')->count(),
            'out_of_stock' => $products->where('status', 'out')->count(),
            // valuation at cost (same basis as the product list) and at retail price
            'total_value' => (float) $products->where('stock_mode','product')->sum(fn ($p) => max(0, $p['stock_quantity']) * $p['cost_price']),
            'retail_value' => (float) $products->where('stock_mode','product')->sum(fn ($p) => max(0, $p['stock_quantity']) * $p['price']),
        ];

        // Stock moved in/out over the last 7 days
        $week = StockLedger::where('store_id', $storeId)->whereHas('product', fn ($q) => $q->where('store_id', $storeId))
            ->where('created_at', '>=', today()->subDays(6))
            ->selectRaw('SUM(CASE WHEN quantity > 0 THEN quantity ELSE 0 END) as incoming, SUM(CASE WHEN quantity < 0 THEN -quantity ELSE 0 END) as outgoing')
            ->first();

        $recentMovements = StockLedger::where('store_id', $storeId)->whereHas('product', fn ($q) => $q->where('store_id', $storeId))
            ->with(['product:id,name,unit', 'user:id,name'])
            ->latest()
            ->limit(12)
            ->get()
            ->map(fn ($ledger) => [
                'id' => $ledger->id,
                'product_name' => $ledger->product?->name,
                'unit' => $ledger->product?->unit,
                'type' => $ledger->type,
                'quantity' => (int) $ledger->quantity,
                'notes' => $ledger->notes,
                'user_name' => $ledger->user?->name,
                'created_at' => $ledger->created_at->toISOString(),
            ]);

        return Inertia::render('Inventory/Index', [
            'products' => $products,
            'stats' => $stats,
            'week' => ['incoming' => (int) ($week->incoming ?? 0), 'outgoing' => (int) ($week->outgoing ?? 0)],
            'recentMovements' => $recentMovements,
        ]);
    }
}
