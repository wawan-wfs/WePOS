<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Product;
use App\Models\Discount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController
{
    public function products(Request $request): JsonResponse
    {
        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'category_id' => ['sometimes', 'integer', 'min:1'],
            'q' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);

        $store = $request->user()->store;
        $query = $store->products()->active()->with([
            'category' => fn ($category) => $category->where('store_id', $store->id)->active(),
        ]);

        if (isset($input['category_id'])) {
            $query->whereHas('category', fn ($category) => $category
                ->where('store_id', $store->id)->active()->whereKey($input['category_id']));
        }

        if (!empty($input['q'])) {
            $query->search($input['q']);
        }

        $page = $query->orderBy('name')->orderBy('id')
            ->paginate(100, ['*'], 'page', (int) ($input['page'] ?? 1));

        return $this->json([
            'data' => $page->getCollection()->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'price' => $product->price,
                'category_id' => $product->category?->id,
                'category' => $product->category ? ['name' => $product->category->name] : null,
                'stock' => (int) $product->stock_quantity,
                'track_stock' => $product->track_stock,
                'has_modifiers' => $product->has_modifiers,
                'has_variants' => $product->has_variants,
                'stock_mode' => $product->stock_mode,
            ]),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    public function detail(Request $request, int $id): JsonResponse
    {
        $store = $request->user()->store;
        $product = $store->products()->active()->whereKey($id)->with([
            'variants' => fn ($q) => $q->where('is_active', true)->orderBy('id'),
            'modifiers' => fn ($q) => $q->where('modifiers.store_id', $store->id)->active()->orderBy('modifiers.id'),
            'modifiers.options' => fn ($q) => $q->where('is_active', true),
        ])->firstOrFail();

        return $this->json([
            'id' => $product->id, 'name' => $product->name, 'price' => $product->price,
            'stock' => (int) $product->stock_quantity, 'track_stock' => $product->track_stock,
            'stock_mode'=>$product->stock_mode,
            'variants' => $product->variants->map(fn ($v) => [
                'id' => $v->id, 'name' => $v->name, 'price' => $v->price,
                'stock'=> $product->stock_mode==='variant'?(int)$v->stock_quantity:null,
                'modifier_group_ids'=>$v->modifier_group_ids,
                'modifier_option_ids'=>$v->modifier_option_ids,
            ]),
            'modifiers' => $product->modifiers->map(fn ($m) => [
                'id' => $m->id, 'name' => $m->name, 'is_required' => $m->is_required,
                'min_selections' => $m->min_selections, 'max_selections' => $m->max_selections,
                'options' => $m->options->map(fn ($o) => [
                    'id' => $o->id, 'name' => $o->name, 'price' => $o->price,
                ]),
            ]),
        ]);
    }

    public function vouchers(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->checkPermissionTo('apply_discount', 'web'), 403);
        $input = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000']]);
        $page = Discount::where('store_id', $user->store_id)->active()->valid()
            ->where(fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('usage_count', '<', 'usage_limit'))
            ->orderBy('name')->orderBy('id')->paginate(50, ['*'], 'page', (int) ($input['page'] ?? 1));

        return $this->json([
            'data' => $page->getCollection()->map(fn ($d) => [
                'id' => $d->id, 'name' => $d->name, 'code' => $d->code,
                'type' => $d->type, 'value' => $d->value, 'min_order' => $d->min_order,
                'max_discount' => $d->max_discount,
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
            'preview_only' => true,
        ]);
    }

    public function categories(Request $request): JsonResponse
    {
        $store = $request->user()->store;
        $categories = $store->categories()->active()->ordered()
            ->select(['id', 'name', 'position'])
            ->withCount(['products' => fn ($products) => $products->where('store_id', $store->id)->active()])
            ->get();

        return $this->json(['data' => $categories->map(fn ($category) => [
            'id' => $category->id,
            'name' => $category->name,
            'products_count' => $category->products_count,
        ])]);
    }

    public function settings(Request $request): JsonResponse
    {
        $store = $request->user()->store;
        $settings = $store->settings;

        return $this->json([
            'id' => $store->id,
            'name' => $store->name,
            'address' => $store->address,
            'phone' => $store->phone,
            'currency' => $store->currency,
            'tax_rate' => (float) $store->tax_rate,
            'service_charge' => (float) ($settings['service_charge_percentage'] ?? $store->service_charge),
            'settings' => [
                'tax_enabled' => (bool) $settings['tax_enabled'],
                'service_charge_enabled' => (bool) $settings['service_charge_enabled'],
                'auto_print_receipt' => (bool) $settings['auto_print_receipt'],
                'order_prefix' => $settings['order_prefix'],
            ],
            'receipt' => [
                'header' => $store->receipt_header ?? $settings['receipt_header'],
                'footer' => $store->receipt_footer ?? $settings['receipt_footer'],
            ],
        ]);
    }

    private function json(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'no-store, private');
    }
}
