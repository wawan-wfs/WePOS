<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Ingredient;
use App\Models\Modifier;
use App\Models\Product;
use App\Models\ProductChannelPrice;
use App\Models\ProductRecipe;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $query = Product::where('store_id', $user->store_id)
            ->with(['category:id,name']);

        // Search
        if ($search = $request->input('search')) {
            $query->search($search);
        }

        // Filter by category
        if ($categoryId = $request->input('category')) {
            $query->where('category_id', $categoryId);
        }

        // Filter by status
        if ($request->has('active')) {
            $query->where('is_active', $request->boolean('active'));
        }

        // Filter by stock
        if ($request->input('low_stock')) {
            $query->lowStock();
        }

        $sort = in_array($request->input('sort'), ['name', 'price', 'stock_quantity', 'created_at'], true) ? $request->input('sort') : 'name';
        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';

        $products = $query->orderBy($sort, $dir)
            ->paginate(24)
            ->withQueryString();

        $all = fn () => Product::where('store_id', $user->store_id);
        $stats = [
            'total' => $all()->count(),
            'active' => $all()->where('is_active', true)->count(),
            'low_stock' => $all()->lowStock()->where('stock_quantity', '>', 0)->count(),
            'out_of_stock' => $all()->where('track_stock', true)->where('stock_quantity', '<=', 0)->count(),
            'inventory_value' => (float) $all()->where('track_stock', true)->selectRaw('COALESCE(SUM(stock_quantity * COALESCE(cost_price, 0)), 0) as v')->value('v'),
        ];

        $categories = Category::where('store_id', $user->store_id)
            ->active()
            ->ordered()
            ->get(['id', 'name']);

        return Inertia::render('Products/Index', [
            'products' => $products,
            'categories' => $categories,
            'stats' => $stats,
            'filters' => [
                'search' => $request->input('search', ''),
                'category' => $request->input('category', ''),
                'active' => $request->input('active', ''),
                'low_stock' => $request->boolean('low_stock') ? '1' : '',
                'sort' => $sort,
                'dir' => $dir,
            ],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): Response
    {
        $user = $request->user();

        $categories = Category::where('store_id', $user->store_id)
            ->active()
            ->ordered()
            ->get(['id', 'name']);

        $modifiers = Modifier::where('store_id', $user->store_id)
            ->with('options')
            ->get(['id', 'name', 'is_required']);

        return Inertia::render('Products/Create', [
            'categories' => $categories,
            'modifiers' => $modifiers,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'sku' => ['nullable', 'string', 'max:100'],
            'barcode' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'unit' => ['required', 'string', 'max:50'],
            'track_stock' => ['boolean'],
            'stock_quantity' => ['nullable', 'integer', 'min:0'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
            'is_featured' => ['boolean'],
            'kitchen_station' => ['nullable', 'in:kitchen,bar,pastry,all'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'modifier_ids' => ['nullable', 'array'],
            'modifier_ids.*' => [Rule::exists('modifiers', 'id')->where('store_id', $user->store_id)],
            'variants' => ['nullable', 'array', 'max:50'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['required', 'string', 'max:120'],
            'variants.*.price' => ['required', 'numeric', 'min:0'],
            'variants.*.cost_price' => ['nullable', 'numeric', 'min:0'],
            'variants.*.stock_quantity' => ['nullable', 'integer', 'min:0'],
            'variants.*.sku' => ['nullable', 'string', 'max:100'],
            'variants.*.barcode' => ['nullable', 'string', 'max:100'],
            'variants.*.is_active' => ['nullable', 'boolean'],
            'variants_submitted' => ['nullable', 'boolean'],
            'channel_prices' => ['nullable', 'array'],
            'channel_prices.*' => ['nullable', 'numeric', 'min:0'],
        ]);

        if (!empty($validated['category_id']) && !Category::where('store_id', $user->store_id)->whereKey($validated['category_id'])->exists()) {
            return back()->withErrors(['category_id' => 'Kategori tidak valid.']);
        }

        // Handle image upload
        $imagePath = null;
        if ($request->hasFile('image')) {
            $file = $request->file('image');
            $basename = Str::slug($validated['name']) . '_' . time() . '.' . $file->getClientOriginalExtension();
            $imagePath = $file->storeAs('products', $basename, 'public');
        }

        $initialStock = (int) ($validated['stock_quantity'] ?? 0);
        $modifierIds = $validated['modifier_ids'] ?? [];
        $variants = $validated['variants'] ?? [];

        DB::transaction(function () use ($user, $validated, $imagePath, $initialStock, $modifierIds, $variants) {
            $product = Product::create([
                'store_id' => $user->store_id,
                'name' => $validated['name'],
                'slug' => Product::uniqueSlug($user->store_id, $validated['name']),
                'category_id' => $validated['category_id'] ?? null,
                'sku' => $validated['sku'] ?? strtoupper(Str::random(8)),
                'barcode' => $validated['barcode'] ?? null,
                'description' => $validated['description'] ?? null,
                'image' => $imagePath,
                'price' => $validated['price'],
                'cost_price' => $validated['cost_price'] ?? null,
                'unit' => $validated['unit'],
                'track_stock' => $validated['track_stock'] ?? true,
                'stock_quantity' => 0,
                'low_stock_threshold' => $validated['low_stock_threshold'] ?? 10,
                'is_active' => $validated['is_active'] ?? true,
                'is_featured' => $validated['is_featured'] ?? false,
                'has_variants' => !empty($variants),
                'has_modifiers' => !empty($modifierIds),
                'kitchen_station' => $validated['kitchen_station'] ?? 'kitchen',
            ]);

            if (!empty($modifierIds)) {
                $product->modifiers()->sync($modifierIds);
            }

            if (!empty($variants)) {
                $this->syncVariants($product, $variants, $user);
            } elseif ($initialStock > 0) {
                // Create initial stock ledger entry and set initial stock exactly once
                $product->adjustStock(
                    $initialStock,
                    'in',
                    'Stok awal',
                    $user->id
                );
            }

            if (!empty($validated['channel_prices'])) {
                $this->syncChannelPrices($product, $validated['channel_prices']);
            }
        });

        return redirect()->route('products.index')
            ->with('success', 'Produk berhasil dibuat.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Product $product): Response
    {
        $user = $request->user();

        if ($product->store_id !== $user->store_id) {
            abort(403);
        }

        $product->load(['category', 'variants', 'modifiers.options', 'taxes']);

        // Recent stock movements
        $stockMovements = $product->stockLedgers()
            ->with('user:id,name')
            ->orderBy('created_at', 'desc')
            ->limit(15)
            ->get();

        // Sales performance (revenue orders only: paid and not voided/refunded)
        $sold = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->where('orders.store_id', $user->store_id)
            ->where('order_items.product_id', $product->id)
            ->whereNull('orders.deleted_at')
            ->where('orders.payment_status', 'paid')
            ->where('orders.status', '!=', 'cancelled');

        $totals = (clone $sold)->selectRaw('COALESCE(SUM(order_items.quantity), 0) as qty, COALESCE(SUM(order_items.subtotal), 0) as revenue')->first();
        $dailyRows = (clone $sold)
            ->where('orders.created_at', '>=', today()->subDays(13))
            ->selectRaw(\App\Support\SqlDate::day('orders.created_at').' as bucket, SUM(order_items.quantity) as qty')
            ->groupBy('bucket')
            ->pluck('qty', 'bucket');

        $sales = [
            'quantity' => (int) $totals->qty,
            'revenue' => (float) $totals->revenue,
            'last_14_days' => collect(range(13, 0))->map(fn ($i) => (int) ($dailyRows[today()->subDays($i)->format('Y-m-d')] ?? 0))->values(),
            'last_sold_at' => (clone $sold)->max('orders.created_at'),
        ];

        return Inertia::render('Products/Show', [
            'product' => $product,
            'stockMovements' => $stockMovements,
            'sales' => $sales,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, Product $product): Response
    {
        $user = $request->user();

        if ($product->store_id !== $user->store_id) {
            abort(403);
        }

        $categories = Category::where('store_id', $user->store_id)
            ->active()
            ->ordered()
            ->get(['id', 'name']);

        $modifiers = Modifier::where('store_id', $user->store_id)
            ->with('options')
            ->get(['id', 'name', 'is_required']);

        // Load product's current modifiers, variants, channel prices and BOM recipes
        $product->load(['modifiers', 'variants' => fn ($q) => $q->orderBy('id'), 'channelPrices']);
        $ingredients = Ingredient::where('store_id', $user->store_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'cost_per_unit', 'stock_quantity']);

        $recipes = $product->recipes()
            ->whereNull('variant_id')
            ->with('ingredient:id,name,unit,cost_per_unit')
            ->get()
            ->map(fn (ProductRecipe $r) => [
                'id' => $r->id,
                'ingredient_id' => $r->ingredient_id,
                'quantity' => (float) $r->quantity,
            ])
            ->values();

        return Inertia::render('Products/Edit', [
            'product' => $product,
            'categories' => $categories,
            'modifiers' => $modifiers,
            'ingredients' => $ingredients,
            'recipes' => $recipes,
        ]);
    }

    /**
     * Sync BOM ingredient recipes for a product and optionally update product HPP cost.
     */
    public function syncRecipes(Request $request, Product $product)
    {
        $user = $request->user();
        abort_unless($product->store_id === $user->store_id, 403);

        $validated = $request->validate([
            'recipes' => ['present', 'array', 'max:50'],
            'recipes.*.ingredient_id' => ['required', Rule::exists('ingredients', 'id')->where('store_id', $user->store_id)],
            'recipes.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:1000000'],
            'apply_bom_cost' => ['nullable', 'boolean'],
        ]);

        $bomCost = DB::transaction(function () use ($product, $user, $validated) {
            $product->recipes()->whereNull('variant_id')->delete();

            $merged = [];
            foreach ($validated['recipes'] as $row) {
                $id = (int) $row['ingredient_id'];
                $merged[$id] = round(($merged[$id] ?? 0) + (float) $row['quantity'], 3);
            }

            foreach ($merged as $ingredientId => $qty) {
                ProductRecipe::create([
                    'store_id' => $user->store_id,
                    'product_id' => $product->id,
                    'variant_id' => null,
                    'ingredient_id' => $ingredientId,
                    'quantity' => $qty,
                ]);
            }

            return $product->bomCost(null);
        });

        if ($request->boolean('apply_bom_cost') && $bomCost !== null) {
            $product->update(['cost_price' => $bomCost]);
        }

        ActivityLogger::log('product', 'recipes_updated', "Memperbarui resep {$product->name}", $product, [
            'bom_cost' => $bomCost,
        ], $user);

        return back()->with('success', 'Resep bahan baku produk berhasil disimpan.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Product $product)
    {
        $user = $request->user();

        if ($product->store_id !== $user->store_id) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'sku' => ['nullable', 'string', 'max:100'],
            'barcode' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'unit' => ['required', 'string', 'max:50'],
            'track_stock' => ['boolean'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
            'is_featured' => ['boolean'],
            'kitchen_station' => ['nullable', 'in:kitchen,bar,pastry,all'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
            'modifier_ids' => ['nullable', 'array'],
            'modifier_ids.*' => [Rule::exists('modifiers', 'id')->where('store_id', $user->store_id)],
            'variants' => ['nullable', 'array', 'max:50'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['required', 'string', 'max:120'],
            'variants.*.price' => ['required', 'numeric', 'min:0'],
            'variants.*.cost_price' => ['nullable', 'numeric', 'min:0'],
            'variants.*.stock_quantity' => ['nullable', 'integer', 'min:0'],
            'variants.*.sku' => ['nullable', 'string', 'max:100'],
            'variants.*.barcode' => ['nullable', 'string', 'max:100'],
            'variants.*.is_active' => ['nullable', 'boolean'],
            'variants_submitted' => ['nullable', 'boolean'],
            'channel_prices' => ['nullable', 'array'],
            'channel_prices.*' => ['nullable', 'numeric', 'min:0'],
        ]);

        if (!empty($validated['category_id']) && !Category::where('store_id', $user->store_id)->whereKey($validated['category_id'])->exists()) {
            return back()->withErrors(['category_id' => 'Kategori tidak valid.']);
        }

        // Image: replace, remove, or keep
        $imagePath = $product->image;
        if ($request->hasFile('image')) {
            $file = $request->file('image');
            $basename = Str::slug($validated['name']).'_'.time().'.'.$file->getClientOriginalExtension();
            $imagePath = $file->storeAs('products', $basename, 'public');
            $this->deleteImage($product->image);
        } elseif (!empty($validated['remove_image'])) {
            $this->deleteImage($product->image);
            $imagePath = null;
        }

        DB::transaction(function () use ($request, $product, $user, $validated, $imagePath) {
            $product->update([
                'image' => $imagePath,
                'name' => $validated['name'],
                'slug' => $product->name === $validated['name']
                    ? $product->slug
                    : Product::uniqueSlug($user->store_id, $validated['name'], $product->id),
                'category_id' => $validated['category_id'] ?? null,
                'sku' => $validated['sku'] ?? $product->sku,
                'barcode' => $validated['barcode'] ?? null,
                'description' => $validated['description'] ?? null,
                'price' => $validated['price'],
                'cost_price' => $validated['cost_price'] ?? null,
                'unit' => $validated['unit'],
                'track_stock' => $validated['track_stock'] ?? true,
                'low_stock_threshold' => $validated['low_stock_threshold'] ?? 10,
                'is_active' => $validated['is_active'] ?? true,
                'is_featured' => $validated['is_featured'] ?? false,
                'has_modifiers' => !empty($validated['modifier_ids']),
                'kitchen_station' => $validated['kitchen_station'] ?? ($product->kitchen_station ?: 'kitchen'),
            ]);

            // Sync modifiers
            $product->modifiers()->sync($validated['modifier_ids'] ?? []);

            if ($request->has('variants') || $request->boolean('variants_submitted')) {
                $this->syncVariants($product, $validated['variants'] ?? [], $user);
            }

            if ($request->has('channel_prices')) {
                $this->syncChannelPrices($product, $validated['channel_prices'] ?? []);
            }
        });

        return redirect()->route('products.index')
            ->with('success', 'Produk berhasil diupdate.');
    }

    /**
     * Upsert or remove per-channel delivery pricing overrides.
     *
     * @param  array<string, mixed>  $channelPrices
     */
    private function syncChannelPrices(Product $product, array $channelPrices): void
    {
        foreach (['gofood', 'grabfood', 'shopeefood'] as $channel) {
            $raw = $channelPrices[$channel] ?? null;
            if ($raw === null || $raw === '') {
                ProductChannelPrice::where('product_id', $product->id)->where('channel', $channel)->delete();
                continue;
            }

            ProductChannelPrice::updateOrCreate(
                ['product_id' => $product->id, 'channel' => $channel],
                ['store_id' => $product->store_id, 'price' => (float) $raw, 'is_active' => true]
            );
        }
    }

    /**
     * Upsert / remove product variants and keep product-level stock synchronized when tracked.
     *
     * @param  array<int, array<string, mixed>>  $variants
     */
    private function syncVariants(Product $product, array $variants, User $user): void
    {
        $keepIds = [];

        foreach ($variants as $row) {
            $variantId = isset($row['id']) ? (int) $row['id'] : null;
            $payload = [
                'name' => $row['name'],
                'sku' => !empty($row['sku']) ? $row['sku'] : null,
                'barcode' => !empty($row['barcode']) ? $row['barcode'] : null,
                'price' => (float) $row['price'],
                'cost_price' => isset($row['cost_price']) && $row['cost_price'] !== '' ? (float) $row['cost_price'] : null,
                'stock_quantity' => max(0, (int) ($row['stock_quantity'] ?? 0)),
                'is_active' => array_key_exists('is_active', $row) ? (bool) $row['is_active'] : true,
            ];

            if ($variantId) {
                $existing = ProductVariant::where('product_id', $product->id)->find($variantId);
                if ($existing) {
                    $existing->update($payload);
                    $keepIds[] = $existing->id;
                    continue;
                }
            }

            $created = ProductVariant::create($payload + ['product_id' => $product->id]);
            $keepIds[] = $created->id;
        }

        $product->variants()->when(!empty($keepIds), fn ($q) => $q->whereNotIn('id', $keepIds))->delete();

        $hasVariants = count($keepIds) > 0;
        $product->has_variants = $hasVariants;
        $product->save();

        if ($hasVariants && $product->track_stock) {
            $variantStockSum = (int) $product->variants()->where('is_active', true)->sum('stock_quantity');
            $delta = $variantStockSum - (int) $product->stock_quantity;
            if ($delta !== 0) {
                $product->adjustStock($delta, 'adjustment', 'Sinkronisasi stok varian', $user->id);
            }
        }
    }

    /**
     * Flip the active flag (used by the quick switch on the product list).
     */
    public function toggle(Request $request, Product $product)
    {
        abort_unless($product->store_id === $request->user()->store_id, 403);

        $product->update(['is_active' => !$product->is_active]);

        return back()->with('success', $product->is_active ? "{$product->name} diaktifkan." : "{$product->name} dinonaktifkan.");
    }

    private function deleteImage(?string $path): void
    {
        if ($path && !str_starts_with($path, 'http')) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete(ltrim(str_replace('/storage/', '', $path), '/'));
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Product $product)
    {
        $user = $request->user();

        if ($product->store_id !== $user->store_id) {
            abort(403);
        }

        $product->delete();

        return redirect()->route('products.index')
            ->with('success', 'Produk berhasil dihapus.');
    }

    /**
     * Adjust product stock
     */
    public function adjustStock(Request $request, Product $product)
    {
        $user = $request->user();

        if ($product->store_id !== $user->store_id) {
            abort(403);
        }

        $validated = $request->validate([
            'quantity' => ['required', 'integer'],
            'type' => ['required', 'in:in,out,adjustment'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $delta = $validated['type'] === 'out' ? -abs($validated['quantity']) : $validated['quantity'];

        $error = DB::transaction(function () use ($product, $delta, $validated, $user) {
            $locked = Product::lockForUpdate()->findOrFail($product->id);
            if ($locked->stock_quantity + $delta < 0) {
                return "Stok {$locked->name} tidak boleh kurang dari 0 (tersedia: {$locked->stock_quantity}).";
            }

            $locked->adjustStock($delta, $validated['type'], $validated['notes'] ?? null, $user->id);

            ActivityLogger::log('stock', $validated['type'], "Penyesuaian stok {$locked->name}: ".($delta > 0 ? '+' : '').$delta, $locked, [
                'quantity' => $delta,
                'notes' => $validated['notes'] ?? null,
            ], $user);

            return null;
        });

        if ($error !== null) {
            return back()->with('error', $error);
        }

        return back()->with('success', 'Stok berhasil diupdate.');
    }
}
