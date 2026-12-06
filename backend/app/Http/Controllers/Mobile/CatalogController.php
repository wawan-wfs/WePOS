<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController
{
    public function products(Request $request): JsonResponse
    {
        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'category_id' => ['sometimes', 'integer', 'min:1'],
        ]);

        $store = $request->user()->store;
        $query = $store->products()->active()->with([
            'category' => fn ($category) => $category->where('store_id', $store->id)->active(),
            'variants' => fn ($variants) => $variants->where('is_active', true),
            'modifiers' => fn ($modifiers) => $modifiers->where('is_active', true),
            'modifiers.options' => fn ($options) => $options->where('is_active', true)->orderBy('position'),
        ]);

        if (isset($input['category_id'])) {
            $query->whereHas('category', fn ($category) => $category
                ->where('store_id', $store->id)->active()->whereKey($input['category_id']));
        }

        $page = $query->orderBy('name')->orderBy('id')
            ->paginate(100, ['*'], 'page', (int) ($input['page'] ?? 1));

        return $this->json([
            'data' => $page->getCollection()->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'price' => $product->price,
                'category_id' => $product->category?->id,
                'category' => $product->category ? ['name' => $product->category->name] : null,
                'stock' => (int) $product->stock_quantity,
                'track_stock' => $product->track_stock,
                'has_modifiers' => $product->has_modifiers,
                'has_variants' => $product->has_variants,
                'variants' => $product->variants->map(fn ($variant) => [
                    'id' => $variant->id,
                    'name' => $variant->name,
                    'price' => (float) $variant->price,
                    'stock' => (int) $variant->stock_quantity,
                ])->values()->all(),
                'modifiers' => $product->modifiers->map(fn ($modifier) => [
                    'id' => $modifier->id,
                    'name' => $modifier->name,
                    'is_required' => $modifier->is_required,
                    'min_selections' => (int) $modifier->min_selections,
                    'max_selections' => (int) $modifier->max_selections,
                    'options' => $modifier->options->map(fn ($option) => [
                        'id' => $option->id,
                        'name' => $option->name,
                        'price' => (float) $option->price,
                        'is_default' => $option->is_default,
                    ])->values()->all(),
                ])->values()->all(),
            ]),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ],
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
                'tax_inclusive' => (bool) ($settings['tax_inclusive'] ?? false),
                'tax_on_service_charge' => (bool) ($settings['tax_on_service_charge'] ?? false),
                'service_charge_enabled' => (bool) $settings['service_charge_enabled'],
                'cash_rounding' => (int) ($settings['cash_rounding'] ?? 0),
                'blind_shift_close' => (bool) ($settings['blind_shift_close'] ?? false),
                'kds_sla_minutes' => (int) ($settings['kds_sla_minutes'] ?? 15),
                'qris_provider' => (string) ($settings['qris_provider'] ?? 'manual'),
                'delivery_channels' => $settings['delivery_channels'] ?? [],
                'auto_print_receipt' => (bool) $settings['auto_print_receipt'],
                'order_prefix' => $settings['order_prefix'],
                'loyalty_point_value' => (int) ($settings['loyalty_point_value'] ?? 1),
                'loyalty_idr_per_point' => (int) ($settings['loyalty_idr_per_point'] ?? 1000),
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
