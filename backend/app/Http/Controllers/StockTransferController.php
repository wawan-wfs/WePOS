<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class StockTransferController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $storeId = (int) $user->store_id;

        $transfers = StockTransfer::with(['fromStore:id,name', 'toStore:id,name', 'user:id,name', 'receiver:id,name', 'items'])
            ->where(fn ($q) => $q->where('from_store_id', $storeId)->orWhere('to_store_id', $storeId))
            ->latest('id')
            ->limit(50)
            ->get();

        $otherStores = $user->accessibleStores()
            ->filter(fn ($s) => (int) $s->id !== $storeId)
            ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])
            ->values();

        $products = Product::where('store_id', $storeId)
            ->active()
            ->where('track_stock', true)
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'unit', 'stock_quantity']);

        return Inertia::render('StockTransfers/Index', [
            'transfers' => $transfers,
            'otherStores' => $otherStores,
            'products' => $products,
            'currentStoreId' => $storeId,
            'isOwner' => $user->hasRole('owner'),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $fromStoreId = (int) $user->store_id;

        $validated = $request->validate([
            'to_store_id' => ['required', 'integer', 'different:' . $fromStoreId, 'exists:stores,id'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $toStoreId = (int) $validated['to_store_id'];
        if ($toStoreId === $fromStoreId || !$user->accessibleStores()->contains('id', $toStoreId)) {
            return back()->withErrors(['to_store_id' => 'Outlet tujuan tidak valid atau tidak dapat diakses.']);
        }

        $error = DB::transaction(function () use ($user, $fromStoreId, $toStoreId, $validated) {
            $merged = [];
            foreach ($validated['items'] as $row) {
                $pid = (int) $row['product_id'];
                $merged[$pid] = ($merged[$pid] ?? 0) + (int) $row['quantity'];
            }

            $lockedProducts = [];
            foreach ($merged as $pid => $qty) {
                $product = Product::where('store_id', $fromStoreId)->lockForUpdate()->find($pid);
                if (!$product) {
                    return 'Salah satu produk tidak ditemukan di outlet asal.';
                }
                if ($product->track_stock && (int) $product->stock_quantity < $qty) {
                    return "Stok {$product->name} di outlet asal tidak mencukupi (tersedia: {$product->stock_quantity}).";
                }
                $lockedProducts[$pid] = $product;
            }

            $number = 'TRF-' . now()->format('ymd') . '-' . strtoupper(substr(uniqid('', true), -4));
            $transfer = StockTransfer::create([
                'transfer_number' => $number,
                'from_store_id' => $fromStoreId,
                'to_store_id' => $toStoreId,
                'user_id' => $user->id,
                'status' => 'in_transit',
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($merged as $pid => $qty) {
                $product = $lockedProducts[$pid];
                if ($product->track_stock) {
                    $product->adjustStock(-$qty, 'transfer', "Transfer keluar #{$number}", $user->id, 'stock_transfer', $transfer->id);
                }

                StockTransferItem::create([
                    'stock_transfer_id' => $transfer->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'quantity' => $qty,
                ]);
            }

            ActivityLogger::log('stock_transfer', 'created', "Membuat transfer stok {$number}", $transfer, [
                'to_store_id' => $toStoreId,
                'items' => count($merged),
            ], $user);

            return null;
        });

        if ($error !== null) {
            return back()->with('error', $error);
        }

        return back()->with('success', 'Transfer stok berhasil dibuat dan stok outlet asal telah dikurangi.');
    }

    public function receive(Request $request, StockTransfer $transfer)
    {
        $user = $request->user();
        $storeId = (int) $user->store_id;

        if ((int) $transfer->to_store_id !== $storeId) {
            abort(403, 'Hanya outlet tujuan yang dapat menerima transfer ini.');
        }

        $error = DB::transaction(function () use ($transfer, $user, $storeId) {
            $locked = StockTransfer::lockForUpdate()->with('items')->findOrFail($transfer->id);
            if ($locked->status === 'received') {
                return 'Transfer stok ini sudah diterima sebelumnya.';
            }

            foreach ($locked->items as $item) {
                $source = Product::withoutGlobalScope('store')->find($item->product_id);
                $dest = Product::withoutGlobalScope('store')
                    ->where('store_id', $storeId)
                    ->when($item->sku, fn ($q) => $q->where('sku', $item->sku), fn ($q) => $q->where('name', $item->product_name))
                    ->lockForUpdate()
                    ->first();

                if (!$dest) {
                    $dest = Product::withoutGlobalScope('store')->create([
                        'store_id' => $storeId,
                        'name' => $item->product_name,
                        'slug' => Product::uniqueSlug($storeId, $item->product_name),
                        'sku' => $item->sku ?: strtoupper(substr(uniqid(), -6)),
                        'price' => $source?->price ?? 0,
                        'cost_price' => $source?->cost_price,
                        'unit' => $source?->unit ?? 'pcs',
                        'track_stock' => true,
                        'stock_quantity' => 0,
                        'low_stock_threshold' => $source?->low_stock_threshold ?? 10,
                        'is_active' => true,
                        'kitchen_station' => $source?->kitchen_station ?? 'kitchen',
                    ]);
                }

                $dest->adjustStock((int) $item->quantity, 'transfer', "Transfer masuk #{$locked->transfer_number}", $user->id, 'stock_transfer', $locked->id);
                $item->update(['target_product_id' => $dest->id]);
            }

            $locked->update([
                'status' => 'received',
                'received_by' => $user->id,
                'received_at' => now(),
            ]);

            ActivityLogger::log('stock_transfer', 'received', "Menerima transfer stok {$locked->transfer_number}", $locked, [], $user);

            return null;
        });

        if ($error !== null) {
            return back()->with('error', $error);
        }

        return back()->with('success', "Transfer #{$transfer->transfer_number} diterima dan stok ditambahkan.");
    }
}
