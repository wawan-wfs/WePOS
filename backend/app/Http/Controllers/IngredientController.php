<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\IngredientLedger;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class IngredientController extends Controller
{
    public function index(Request $request): Response
    {
        $storeId = $request->user()->store_id;

        $ingredients = Ingredient::where('store_id', $storeId)
            ->orderBy('name')
            ->get()
            ->map(fn (Ingredient $item) => [
                'id' => $item->id,
                'name' => $item->name,
                'sku' => $item->sku,
                'unit' => $item->unit,
                'stock_quantity' => (float) $item->stock_quantity,
                'low_stock_threshold' => (float) $item->low_stock_threshold,
                'cost_per_unit' => (float) $item->cost_per_unit,
                'is_active' => (bool) $item->is_active,
                'is_low_stock' => (bool) $item->is_low_stock,
                'stock_value' => round(max(0, (float) $item->stock_quantity) * (float) $item->cost_per_unit, 2),
            ])
            ->values();

        $waste30d = (float) IngredientLedger::where('store_id', $storeId)
            ->where('type', 'waste')
            ->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('COALESCE(SUM(ABS(quantity) * COALESCE(unit_cost, 0)), 0) as total')
            ->value('total');

        $stats = [
            'total_ingredients' => $ingredients->count(),
            'low_stock' => $ingredients->where('is_low_stock', true)->count(),
            'total_value' => (float) $ingredients->sum('stock_value'),
            'waste_30d' => $waste30d,
        ];

        $recentLedgers = IngredientLedger::where('store_id', $storeId)
            ->with(['ingredient:id,name,unit', 'user:id,name'])
            ->latest()
            ->limit(25)
            ->get()
            ->map(fn (IngredientLedger $row) => [
                'id' => $row->id,
                'ingredient_name' => $row->ingredient?->name ?? '-',
                'unit' => $row->ingredient?->unit ?? '',
                'type' => $row->type,
                'quantity' => (float) $row->quantity,
                'quantity_before' => (float) $row->quantity_before,
                'quantity_after' => (float) $row->quantity_after,
                'unit_cost' => (float) ($row->unit_cost ?? 0),
                'notes' => $row->notes,
                'user_name' => $row->user?->name ?? '-',
                'created_at' => $row->created_at?->toISOString(),
            ]);

        return Inertia::render('Ingredients/Index', [
            'ingredients' => $ingredients,
            'stats' => $stats,
            'recentLedgers' => $recentLedgers,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:60'],
            'unit' => ['required', 'string', 'max:20'],
            'stock_quantity' => ['nullable', 'numeric', 'min:0'],
            'low_stock_threshold' => ['nullable', 'numeric', 'min:0'],
            'cost_per_unit' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['boolean'],
        ]);

        $user = $request->user();
        $initial = round((float) ($validated['stock_quantity'] ?? 0), 3);

        $ingredient = DB::transaction(function () use ($validated, $user, $initial) {
            $item = Ingredient::create([
                'store_id' => $user->store_id,
                'name' => trim($validated['name']),
                'sku' => !empty($validated['sku']) ? trim($validated['sku']) : null,
                'unit' => trim($validated['unit']),
                'stock_quantity' => 0,
                'low_stock_threshold' => round((float) ($validated['low_stock_threshold'] ?? 0), 3),
                'cost_per_unit' => round((float) ($validated['cost_per_unit'] ?? 0), 4),
                'is_active' => $validated['is_active'] ?? true,
            ]);

            if ($initial > 0) {
                $item->adjustStock($initial, 'in', 'Stok awal bahan baku', $user->id, 'ingredient', $item->id);
            }

            return $item;
        });

        ActivityLogger::log('inventory', 'ingredient_created', "Menambah bahan baku {$ingredient->name}", $ingredient, [
            'stock' => (float) $ingredient->stock_quantity,
            'unit' => $ingredient->unit,
        ], $user);

        return back()->with('success', "Bahan baku {$ingredient->name} berhasil ditambahkan.");
    }

    public function update(Request $request, Ingredient $ingredient)
    {
        abort_unless($ingredient->store_id === $request->user()->store_id, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:60'],
            'unit' => ['required', 'string', 'max:20'],
            'low_stock_threshold' => ['nullable', 'numeric', 'min:0'],
            'cost_per_unit' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['boolean'],
        ]);

        $ingredient->update([
            'name' => trim($validated['name']),
            'sku' => !empty($validated['sku']) ? trim($validated['sku']) : null,
            'unit' => trim($validated['unit']),
            'low_stock_threshold' => round((float) ($validated['low_stock_threshold'] ?? 0), 3),
            'cost_per_unit' => round((float) ($validated['cost_per_unit'] ?? 0), 4),
            'is_active' => $validated['is_active'] ?? $ingredient->is_active,
        ]);

        ActivityLogger::log('inventory', 'ingredient_updated', "Memperbarui bahan baku {$ingredient->name}", $ingredient, [], $request->user());

        return back()->with('success', "Bahan baku {$ingredient->name} diperbarui.");
    }

    public function destroy(Request $request, Ingredient $ingredient)
    {
        abort_unless($ingredient->store_id === $request->user()->store_id, 403);

        DB::transaction(function () use ($ingredient) {
            $ingredient->recipes()->delete();
            $ingredient->delete();
        });

        ActivityLogger::log('inventory', 'ingredient_deleted', "Menghapus bahan baku {$ingredient->name}", $ingredient, [], $request->user());

        return back()->with('success', "Bahan baku {$ingredient->name} dihapus.");
    }

    public function adjust(Request $request, Ingredient $ingredient)
    {
        abort_unless($ingredient->store_id === $request->user()->store_id, 403);

        $validated = $request->validate([
            'type' => ['required', 'in:in,out,adjustment,waste'],
            'quantity' => ['required', 'numeric', 'min:0.001', 'max:1000000'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();
        $qty = round((float) $validated['quantity'], 3);
        $delta = in_array($validated['type'], ['out', 'waste'], true) ? -$qty : $qty;

        if ($validated['type'] === 'adjustment' && $request->boolean('decrease')) {
            $delta = -$qty;
        }

        $result = DB::transaction(function () use ($ingredient, $validated, $delta, $qty, $user) {
            $locked = Ingredient::lockForUpdate()->findOrFail($ingredient->id);
            $current = (float) $locked->stock_quantity;

            if ($delta < 0 && ($current + $delta) < -0.0005) {
                return null;
            }

            $unitCost = isset($validated['unit_cost']) ? (float) $validated['unit_cost'] : (float) $locked->cost_per_unit;
            if ($validated['type'] === 'in' && isset($validated['unit_cost']) && (float) $validated['unit_cost'] > 0) {
                $existingValue = max(0.0, $current) * (float) $locked->cost_per_unit;
                $incomingValue = $qty * (float) $validated['unit_cost'];
                $newStock = max(0.0, $current) + $qty;
                if ($newStock > 0) {
                    $locked->cost_per_unit = round(($existingValue + $incomingValue) / $newStock, 4);
                }
            }

            $ledger = $locked->adjustStock(
                $delta,
                $validated['type'],
                $validated['notes'] ?? null,
                $user->id,
                'ingredient',
                $locked->id,
                $unitCost
            );

            return [$locked, $ledger];
        });

        if (! $result) {
            return back()->with('error', 'Stok bahan baku tidak mencukupi untuk dikurangi.');
        }

        ActivityLogger::log('inventory', 'ingredient_adjusted', "Mutasi {$validated['type']} bahan {$ingredient->name}", $ingredient, [
            'type' => $validated['type'],
            'delta' => $delta,
        ], $user);

        return back()->with('success', "Stok bahan baku {$ingredient->name} diperbarui.");
    }
}
