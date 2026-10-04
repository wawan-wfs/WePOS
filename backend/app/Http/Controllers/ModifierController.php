<?php

namespace App\Http\Controllers;

use App\Models\Modifier;
use App\Models\Product;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ModifierController extends Controller
{
    /**
     * Display a listing of modifiers
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $modifiers = Modifier::where('store_id', $user->store_id)
            ->with('options')
            ->withCount('products')
            ->orderBy('name')
            ->get();

        return Inertia::render('Modifiers/Index', [
            'modifiers' => $modifiers,
        ]);
    }

    /**
     * Store a newly created modifier
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'is_required' => ['boolean'],
            'min_selections' => ['integer', 'min:0'],
            'max_selections' => ['integer', 'min:1', 'gte:min_selections'],
            'options' => ['required', 'array', 'min:1'],
            'options.*.name' => ['required', 'string', 'max:100'],
            'options.*.price' => ['required', 'numeric', 'min:0'],
            'options.*.is_default' => ['boolean'],
        ]);

        $user = $request->user();

        $modifier = Modifier::create([
            'store_id' => $user->store_id,
            'name' => $validated['name'],
            'is_required' => $validated['is_required'] ?? false,
            'min_selections' => $validated['min_selections'] ?? 0,
            'max_selections' => $validated['max_selections'] ?? 1,
        ]);

        foreach ($validated['options'] as $option) {
            $modifier->options()->create([
                'name' => $option['name'],
                'price' => $option['price'],
                'is_default' => $option['is_default'] ?? false,
                'is_active' => true,
            ]);
        }

        return back()->with('success', 'Modifier berhasil ditambahkan.');
    }

    /**
     * Update the specified modifier
     */
    public function update(Request $request, Modifier $modifier)
    {
        $user = $request->user();

        if ($modifier->store_id !== $user->store_id) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'is_required' => ['boolean'],
            'min_selections' => ['integer', 'min:0'],
            'max_selections' => ['integer', 'min:1', 'gte:min_selections'],
            'options' => ['required', 'array', 'min:1'],
            'options.*.id' => ['nullable', 'integer'],
            'options.*.name' => ['required', 'string', 'max:100'],
            'options.*.price' => ['required', 'numeric', 'min:0'],
            'options.*.is_default' => ['boolean'],
        ]);

        $modifier->update([
            'name' => $validated['name'],
            'is_required' => $validated['is_required'] ?? false,
            'min_selections' => $validated['min_selections'] ?? 0,
            'max_selections' => $validated['max_selections'] ?? 1,
        ]);

        // Get existing option IDs
        $existingIds = collect($validated['options'])
            ->pluck('id')
            ->filter()
            ->toArray();

        // Delete removed options
        $modifier->options()->whereNotIn('id', $existingIds)->delete();

        // Update or create options
        foreach ($validated['options'] as $option) {
            if (!empty($option['id'])) {
                // scoped through the relation so another store's option id can never be touched
                $modifier->options()->where('id', $option['id'])->update([
                    'name' => $option['name'],
                    'price' => $option['price'],
                    'is_default' => $option['is_default'] ?? false,
                ]);
            } else {
                $modifier->options()->create([
                    'name' => $option['name'],
                    'price' => $option['price'],
                    'is_default' => $option['is_default'] ?? false,
                    'is_active' => true,
                ]);
            }
        }

        return back()->with('success', 'Modifier berhasil diperbarui.');
    }

    /**
     * Remove the specified modifier
     */
    public function destroy(Request $request, Modifier $modifier)
    {
        $user = $request->user();

        if ($modifier->store_id !== $user->store_id) {
            abort(403);
        }

        $modifier->options()->delete();
        $modifier->delete();

        return back()->with('success', 'Modifier berhasil dihapus.');
    }
}
