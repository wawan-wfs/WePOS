<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Shift;
use App\Models\Table;
use App\Services\OrderException;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Guest-facing self-order: a customer scans the QR on their table.
 *
 * No authenticated user here — so the store scope from BelongsToStore does not
 * apply. Every query below filters by the scanned table's store explicitly.
 */
class SelfOrderController extends Controller
{
    public function show(string $token): Response
    {
        $table = $this->tableForToken($token);
        $store = $table->store;

        $categories = $store->categories()->orderBy('position')->orderBy('name')->get(['id', 'name']);
        $products = Product::where('store_id', $store->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'price', 'category_id', 'image', 'description', 'stock_quantity', 'track_stock'])
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'price' => (float) $p->price,
                'category_id' => $p->category_id,
                'image' => $p->image,
                'description' => $p->description,
                'sold_out' => $p->track_stock && $p->stock_quantity < 1,
            ]);

        return Inertia::render('SelfOrder/Index', [
            'table' => ['name' => $table->name, 'zone' => $table->zone],
            'store' => ['name' => $store->name],
            'categories' => $categories,
            'products' => $products,
        ]);
    }

    public function store(Request $request, string $token, OrderService $orders): JsonResponse|RedirectResponse
    {
        $table = $this->tableForToken($token);
        $store = $table->store;

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'items.*.notes' => ['nullable', 'string', 'max:200'],
            'customer_name' => ['nullable', 'string', 'max:60'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);

        // Guests can send any product id — make sure every line really belongs to this store's menu.
        $productIds = collect($validated['items'])->pluck('product_id')->unique();
        $menuIds = Product::where('store_id', $store->id)->where('is_active', true)->pluck('id');
        if ($productIds->diff($menuIds)->isNotEmpty()) {
            return response()->json(['success' => false, 'error' => 'Menu tidak tersedia.'], 422);
        }

        // Orders belong to the shift on duty; without one the kitchen cannot be billed coherently.
        $shift = Shift::where('store_id', $store->id)->where('status', 'open')->latest('opened_at')->first();
        if (!$shift) {
            return response()->json(['success' => false, 'error' => 'Kasir belum membuka shift. Silakan pesan langsung ke kasir.'], 422);
        }

        $items = collect($validated['items'])
            ->map(fn (array $line) => [
                'product_id' => (int) $line['product_id'],
                'quantity' => (int) $line['quantity'],
                'notes' => $line['notes'] ?? null,
            ])
            ->all();

        try {
            $order = $orders->create($shift->user, $shift, [
                'order_type' => 'dine_in',
                'table_number' => $table->name,
                'customer_id' => null,
                'items' => $items,
                'notes' => trim('Self-order'.(!empty($validated['customer_name']) ? ' — '.$validated['customer_name'] : '')) ?: null,
                'idempotency_key' => $validated['idempotency_key'] ?? null,
            ]);
        } catch (OrderException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], $e->status);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'error' => 'Gagal menyimpan pesanan. Coba lagi.'], 500);
        }

        return back()->with('self_order', [
            'order_number' => $order->order_number,
            'total' => (float) $order->total,
        ]);
    }

    protected function tableForToken(string $token): Table
    {
        $table = Table::findByToken($token);

        // 404 (not 403): the token is the only secret a guest has.
        abort_unless($table && $table->is_active, 404, 'Meja tidak ditemukan.');

        return $table;
    }
}
