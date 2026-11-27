<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Modifier;
use App\Models\Product;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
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
        if ($search = $request->get('search')) {
            $query->search($search);
        }

        // Filter by category
        if ($categoryId = $request->get('category')) {
            $query->where('category_id', $categoryId);
        }

        // Filter by status
        if ($request->has('active')) {
            $query->where('is_active', $request->boolean('active'));
        }

        // Filter by stock
        if ($request->get('low_stock')) {
            $query->lowStock();
        }

        $sort = in_array($request->get('sort'), ['name', 'price', 'stock_quantity', 'created_at'], true) ? $request->get('sort') : 'name';
        $dir = $request->get('dir') === 'desc' ? 'desc' : 'asc';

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
                'search' => $request->get('search', ''),
                'category' => $request->get('category', ''),
                'active' => $request->get('active', ''),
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
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'modifier_ids' => ['nullable', 'array'],
            'modifier_ids.*' => ['integer','distinct',\Illuminate\Validation\Rule::exists('modifiers','id')->where('store_id',$request->user()->store_id)],
        ]);

        $user = $request->user();

        if (!empty($validated['category_id']) && !Category::where('store_id', $user->store_id)->whereKey($validated['category_id'])->exists()) {
            return back()->withErrors(['category_id' => 'Kategori tidak valid.']);
        }

        // Handle image upload
        $imagePath = null;
        if ($request->hasFile('image')) {
            $file = $request->file('image');
            $filename = 'products/' . Str::slug($validated['name']) . '_' . time() . '.' . $file->getClientOriginalExtension();
            $file->storeAs('public', $filename);
            $imagePath = $filename;
        }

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
        ]);

        // Sync modifiers
        if (!empty($validated['modifier_ids'])) {
            $product->modifiers()->sync($validated['modifier_ids']);
        }

        // Create initial stock ledger entry
        if (($validated['stock_quantity'] ?? 0) > 0) {
            $product->adjustStock(
                (int)$validated['stock_quantity'],
                'in',
                'Stok awal',
                $user->id
            );
        }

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
        $sold = \Illuminate\Support\Facades\DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->where('orders.store_id', $user->store_id)
            ->whereNull('orders.deleted_at')
            ->where('order_items.product_id', $product->id)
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
            'variantModifierEnabled'=>config('mobile_checkout.variant_modifier_enabled')&&$user->checkPermissionTo('edit_products','web'),
            'variantModifierRevisions'=>$product->variants->mapWithKeys(fn($v)=>[$v->id=>\App\Services\VariantOptionPolicy::revision($v->modifier_group_ids,$v->modifier_option_ids)]),
            'actualCostPreviewAllowed'=>\App\Services\FinanceAuthorizations::canRead($user)&&$user->checkPermissionTo('view_inventory','web'),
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

        // Load product's current modifiers
        $product->load('modifiers');

        return Inertia::render('Products/Edit', [
            'product' => $product,
            'categories' => $categories,
            'modifiers' => $modifiers,
        ]);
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
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
            'modifier_ids' => ['nullable', 'array'],
            'modifier_ids.*' => ['integer','distinct',\Illuminate\Validation\Rule::exists('modifiers','id')->where('store_id',$request->user()->store_id)],
        ]);

        if (!empty($validated['category_id']) && !Category::where('store_id', $user->store_id)->whereKey($validated['category_id'])->exists()) {
            return back()->withErrors(['category_id' => 'Kategori tidak valid.']);
        }

        // Stage a new image; never delete the previous image before DB commit.
        $newImage=null;$oldImage=null;
        if($request->hasFile('image')){
            $file=$request->file('image');
            $newImage=$file->storeAs('public','products/'.Str::uuid().'.'.$file->extension());
            if(!$newImage)return back()->withErrors(['image'=>'Gambar tidak dapat disimpan.']);
            $newImage=preg_replace('/\Apublic\//','',$newImage);
        }
        try{
            \Illuminate\Support\Facades\DB::transaction(function()use($user,$product,$validated,$newImage,&$oldImage){
                $u=\App\Services\PosWriteGuard::operator($user);
                \App\Models\Store::whereKey($u->store_id)->lockForUpdate()->firstOrFail();
                abort_unless($u->checkPermissionTo('edit_products','web'),403);
                $product=Product::where('store_id',$u->store_id)->whereKey($product->id)->lockForUpdate()->firstOrFail();
                $oldImage=$product->image;
                $imagePath=$newImage!==null?$newImage:(!empty($validated['remove_image'])?null:$oldImage);
                if($product->stock_mode==='variant'&&!($validated['track_stock']??true))throw new \App\Services\OrderException('Stok varian wajib dilacak.',409);
                if(!empty($validated['category_id'])&&!Category::where('store_id',$u->store_id)->whereKey($validated['category_id'])->exists())
                    throw new \App\Services\OrderException('Kategori tidak valid.',409);
                $ids=$validated['modifier_ids']??[];
                if(\App\Models\Modifier::where('store_id',$u->store_id)->whereIn('id',$ids)->count()!==count($ids))
                    throw new \App\Services\OrderException('Modifier tidak valid.',409);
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
        ]);
                $product->modifiers()->sync($ids);
                \App\Services\VariantMasterDataGuard::product($product);
            },3);
        }catch(\App\Services\OrderException $e){
            if($newImage!==null)$this->deleteImage($newImage);
            return back()->withErrors(['modifier_ids'=>$e->getMessage()]);
        }catch(\Throwable $e){
            if($newImage!==null)$this->deleteImage($newImage);
            throw $e;
        }
        if(($newImage!==null||!empty($validated['remove_image']))&&$oldImage!==null)$this->deleteImage($oldImage);

        return redirect()->route('products.index')
            ->with('success', 'Produk berhasil diupdate.');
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

        if($product->stock_mode==='variant')return back()->with('error','Arsipkan produk stok varian; jangan hapus histori.');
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

        abort_unless($user->checkPermissionTo('stock_adjustment','web'),403);
        $delta = match($validated['type']) {'out'=>-abs($validated['quantity']),'in'=>abs($validated['quantity']),default=>(int)$validated['quantity']};

        try {
            \Illuminate\Support\Facades\DB::transaction(function()use($user,$product,$delta,$validated){
                $current=\App\Services\PosWriteGuard::operator($user);
                if (!$current->checkPermissionTo('stock_adjustment','web')) {
                    throw new \App\Services\OrderException('Izin stok berubah.',403);
                }
                $locked=Product::where('store_id',$current->store_id)->whereKey($product->id)->lockForUpdate()->firstOrFail();
                if (!$locked->track_stock || $locked->stock_quantity+$delta<0 || $locked->stock_quantity+$delta>2147483647) {
                    throw new \App\Services\OrderException('Stok atau jumlah penyesuaian tidak valid.');
                }
                $locked->adjustStock($delta,$validated['type'],$validated['notes']??null,$current->id);
                ActivityLogger::log('stock',$validated['type'],'Penyesuaian stok '.$locked->name,$locked,['quantity'=>$delta],$current);
            },3);
        }catch(\App\Services\OrderException $e){
            return back()->with('error',$e->getMessage());
        }

        return back()->with('success', 'Stok berhasil diupdate.');
    }
}
