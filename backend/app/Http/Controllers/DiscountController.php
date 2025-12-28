<?php

namespace App\Http\Controllers;

use App\Models\Discount;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DiscountController extends Controller
{
    /**
     * Display discounts and promos
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $discounts = Discount::where('store_id', $user->store_id)
            ->orderBy('created_at', 'desc')
            ->get();

        $stats = [
            'total_discounts' => $discounts->count(),
            'active_discounts' => $discounts->where('is_active', true)->count(),
            'total_uses' => $discounts->sum('usage_count'),
        ];

        return Inertia::render('Discounts/Index', [
            'discounts' => $discounts,
            'stats' => $stats,
        ]);
    }

    /**
     * Validate discount code
     */
    public function validate(Request $request)
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
            'subtotal' => ['required', 'numeric', 'min:0'],
        ]);

        $user = $request->user();
        $code = strtoupper($validated['code']);
        $subtotal = $validated['subtotal'];

        $discount = Discount::where('store_id', $user->store_id)
            ->where('code', $code)
            ->first();

        if (!$discount) {
            return response()->json([
                'success' => false,
                'message' => 'Kode promo tidak valid.',
            ], 400);
        }

        if (!$discount->isValidFor($subtotal)) {
            if ($subtotal < $discount->min_order) {
                return response()->json([
                    'success' => false,
                    'message' => "Minimum order Rp " . number_format($discount->min_order, 0, ',', '.'),
                ], 400);
            }
            return response()->json([
                'success' => false,
                'message' => 'Kode promo tidak berlaku.',
            ], 400);
        }

        $discountAmount = $discount->calculateDiscount($subtotal);

        return response()->json([
            'success' => true,
            'code' => $code,
            'discount_amount' => $discountAmount,
            'message' => 'Kode promo berhasil diterapkan!',
        ]);
    }

    /**
     * Store a new discount
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', 'unique:discounts,code'],
            'type' => ['required', 'in:percentage,fixed'],
            'value' => ['required', 'numeric', 'min:0'],
            'min_order' => ['required', 'numeric', 'min:0'],
            'max_discount' => ['nullable', 'numeric', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
        ]);

        $user = $request->user();

        Discount::create([
            'store_id' => $user->store_id,
            'code' => strtoupper($validated['code']),
            ...$validated,
        ]);

        return redirect()->back()->with('success', 'Diskon berhasil ditambahkan');
    }

    /**
     * Update existing discount
     */
    public function update(Request $request, Discount $discount)
    {
        $user = $request->user();

        if ($discount->store_id !== $user->store_id) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', 'unique:discounts,code,' . $discount->id],
            'type' => ['required', 'in:percentage,fixed'],
            'value' => ['required', 'numeric', 'min:0'],
            'min_order' => ['required', 'numeric', 'min:0'],
            'max_discount' => ['nullable', 'numeric', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['boolean'],
        ]);

        $validated['code'] = strtoupper($validated['code']);
        $discount->update($validated);

        return redirect()->back()->with('success', 'Diskon berhasil diperbarui');
    }

    /**
     * Delete a discount
     */
    public function destroy(Discount $discount)
    {
        $discount->delete();

        return redirect()->back()->with('success', 'Diskon berhasil dihapus');
    }

    /**
     * Toggle discount active status
     */
    public function toggleStatus(Discount $discount)
    {
        $discount->update(['is_active' => !$discount->is_active]);

        return redirect()->back()->with('success', 'Status diskon berhasil diubah');
    }
}
