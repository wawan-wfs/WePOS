<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $categories = Category::where('store_id', $user->store_id)
            ->withCount('products')
            ->with(['children' => fn ($q) => $q->withCount('products')->ordered()])
            ->whereNull('parent_id')
            ->ordered()
            ->get();

        return Inertia::render('Categories/Index', [
            'intent' => $request->boolean('new') ? 'new' : null,
            'editId' => $request->integer('edit') ?: null,
            'categories' => $categories,
            'parentOptions' => $categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
        ]);
    }

    /**
     * Creating happens in a modal on the index page; keep the old URL working.
     */
    public function create()
    {
        return redirect()->route('categories.index', ['new' => 1]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'parent_id' => ['nullable', 'exists:categories,id'],
            'is_active' => ['boolean'],
        ]);

        $user = $request->user();

        if (!empty($validated['parent_id']) && !Category::where('store_id', $user->store_id)->whereKey($validated['parent_id'])->exists()) {
            return back()->withErrors(['parent_id' => 'Kategori induk tidak valid.']);
        }

        Category::create([
            'store_id' => $user->store_id,
            'name' => $validated['name'],
            'slug' => Category::uniqueSlug($user->store_id, $validated['name']),
            'description' => $validated['description'] ?? null,
            'parent_id' => $validated['parent_id'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
            'position' => Category::where('store_id', $user->store_id)->max('position') + 1,
        ]);

        return redirect()->route('categories.index')
            ->with('success', 'Kategori berhasil dibuat.');
    }

    /**
     * Editing happens in a modal on the index page; keep the old URL working.
     */
    public function edit(Request $request, Category $category)
    {
        abort_unless($category->store_id === $request->user()->store_id, 403);

        return redirect()->route('categories.index', ['edit' => $category->id]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Category $category)
    {
        $user = $request->user();

        if ($category->store_id !== $user->store_id) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'parent_id' => ['nullable', 'exists:categories,id'],
            'is_active' => ['boolean'],
        ]);

        try { \Illuminate\Support\Facades\DB::transaction(function()use($request,$category,$validated){
        $user=\App\Services\MasterDataIntegrity::lock($request->user(),'manage_categories');
        $category=Category::where('store_id',$user->store_id)->whereKey($category->id)->lockForUpdate()->firstOrFail();
        \App\Services\MasterDataIntegrity::categoryParent((int)$user->store_id,(int)$category->id,isset($validated['parent_id'])?(int)$validated['parent_id']:null);
        if(!($validated['is_active']??true))\App\Services\MasterDataIntegrity::categoryArchive($category);
        $category->update([
            'name' => $validated['name'],
            'slug' => $category->name === $validated['name']
                ? $category->slug
                : Category::uniqueSlug($user->store_id, $validated['name'], $category->id),
            'description' => $validated['description'] ?? null,
            'parent_id' => $validated['parent_id'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);
        },3); }catch(\App\Services\OrderException $e){return back()->withErrors(['parent_id'=>$e->getMessage()]);}

        return redirect()->route('categories.index')
            ->with('success', 'Kategori berhasil diupdate.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Category $category)
    {
        $user = $request->user();

        if ($category->store_id !== $user->store_id) {
            abort(403);
        }

        // Check if category has products
        if ($category->products()->exists() || $category->children()->exists()) {
            return back()->with('error', 'Kategori tidak bisa dihapus karena masih memiliki produk.');
        }

        $category->delete();

        return redirect()->route('categories.index')
            ->with('success', 'Kategori berhasil dihapus.');
    }

    /**
     * Persist a new manual order (array of category ids, top to bottom).
     */
    public function reorder(Request $request)
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $storeId = $request->user()->store_id;
        $owned = Category::where('store_id', $storeId)->whereIn('id', $validated['ids'])->pluck('id')->all();

        foreach (array_values($validated['ids']) as $position => $id) {
            if (in_array($id, $owned, true)) {
                Category::whereKey($id)->update(['position' => $position + 1]);
            }
        }

        return back();
    }

    /**
     * Flip the active flag (quick switch on the list).
     */
    public function toggle(Request $request, Category $category)
    {
        abort_unless($category->store_id === $request->user()->store_id, 403);

        try { $category=\Illuminate\Support\Facades\DB::transaction(function()use($request,$category){
            $u=\App\Services\MasterDataIntegrity::lock($request->user(),'manage_categories');
            $c=Category::where('store_id',$u->store_id)->whereKey($category->id)->lockForUpdate()->firstOrFail();
            if($c->is_active)\App\Services\MasterDataIntegrity::categoryArchive($c);
            else \App\Services\MasterDataIntegrity::categoryParent((int)$u->store_id,(int)$c->id,$c->parent_id===null?null:(int)$c->parent_id);
            $c->update(['is_active'=>!$c->is_active]);return $c;
        },3); }catch(\App\Services\OrderException $e){return back()->with('error',$e->getMessage());}

        return back()->with('success', $category->is_active ? "{$category->name} diaktifkan." : "{$category->name} dinonaktifkan.");
    }
}
