<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Discount;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
            ->get()
            ->map(function (Discount $d) {
                $d->setAttribute('status', match (true) {
                    !$d->is_active => 'inactive',
                    $d->end_date && $d->end_date->lt(today()) => 'expired',
                    $d->start_date && $d->start_date->gt(today()) => 'scheduled',
                    $d->usage_limit && $d->usage_count >= $d->usage_limit => 'exhausted',
                    default => 'active',
                });

                return $d;
            });

        $given = (float) Order::where('store_id', $user->store_id)->revenue()->sum('discount_amount');

        $stats = [
            'total_discounts' => $discounts->count(),
            'active_discounts' => $discounts->where('status', 'active')->count(),
            'total_uses' => (int) $discounts->sum('usage_count'),
            'discount_given' => $given,
        ];

        $categories = Category::where('store_id', $user->store_id)->active()->ordered()->get(['id', 'name']);
        $products = Product::where('store_id', $user->store_id)->active()->orderBy('name')->get(['id', 'name', 'category_id']);

        return Inertia::render('Discounts/Index', [
            'discounts' => $discounts->values(),
            'stats' => $stats,
            'categories' => $categories,
            'products' => $products,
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

        if ($reason = $discount->invalidReason((float) $subtotal)) {
            return response()->json([
                'success' => false,
                'message' => $reason,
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
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', Rule::unique('discounts', 'code')->where('store_id', $request->user()->store_id)],
            'type' => ['required', 'in:percentage,fixed'],
            'rule_type' => ['nullable', 'in:voucher,auto_time,bogo,bundle'],
            'auto_apply' => ['nullable', 'boolean'],
            'value' => ['required', 'numeric', 'min:0'],
            'min_order' => ['required', 'numeric', 'min:0'],
            'max_discount' => ['nullable', 'numeric', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'schedule_days' => ['nullable', 'array'],
            'schedule_days.*' => ['integer', 'min:0', 'max:6'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'buy_qty' => ['nullable', 'integer', 'min:1', 'max:99'],
            'get_qty' => ['nullable', 'integer', 'min:1', 'max:99'],
            'target_product_ids' => ['nullable', 'array'],
            'target_product_ids.*' => [Rule::exists('products', 'id')->where('store_id', $request->user()->store_id)],
            'target_category_ids' => ['nullable', 'array'],
            'target_category_ids.*' => [Rule::exists('categories', 'id')->where('store_id', $request->user()->store_id)],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
        ]);

        $user = $request->user();

        if ($validated['type'] === 'percentage' && $validated['value'] > 100) {
            return back()->withErrors(['value' => 'Diskon persen maksimal 100.']);
        }

        Discount::create([
            'store_id' => $user->store_id,
            ...$validated,
            'rule_type' => $validated['rule_type'] ?? 'voucher',
            'auto_apply' => (bool) ($validated['auto_apply'] ?? false),
            'code' => strtoupper($validated['code']),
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

        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', Rule::unique('discounts', 'code')->where('store_id', $user->store_id)->ignore($discount->id)],
            'type' => ['required', 'in:percentage,fixed'],
            'rule_type' => ['nullable', 'in:voucher,auto_time,bogo,bundle'],
            'auto_apply' => ['nullable', 'boolean'],
            'value' => ['required', 'numeric', 'min:0'],
            'min_order' => ['required', 'numeric', 'min:0'],
            'max_discount' => ['nullable', 'numeric', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'schedule_days' => ['nullable', 'array'],
            'schedule_days.*' => ['integer', 'min:0', 'max:6'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'buy_qty' => ['nullable', 'integer', 'min:1', 'max:99'],
            'get_qty' => ['nullable', 'integer', 'min:1', 'max:99'],
            'target_product_ids' => ['nullable', 'array'],
            'target_product_ids.*' => [Rule::exists('products', 'id')->where('store_id', $user->store_id)],
            'target_category_ids' => ['nullable', 'array'],
            'target_category_ids.*' => [Rule::exists('categories', 'id')->where('store_id', $user->store_id)],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['boolean'],
        ]);

        if ($validated['type'] === 'percentage' && $validated['value'] > 100) {
            return back()->withErrors(['value' => 'Diskon persen maksimal 100.']);
        }

        $discount->update([
            ...$validated,
            'rule_type' => $validated['rule_type'] ?? $discount->rule_type ?? 'voucher',
            'auto_apply' => array_key_exists('auto_apply', $validated) ? (bool) $validated['auto_apply'] : $discount->auto_apply,
        ]);

        return redirect()->back()->with('success', 'Diskon berhasil diperbarui');
    }

    /**
     * Delete a discount
     */
    public function destroy(Request $request, Discount $discount)
    {
        abort_unless($discount->store_id === $request->user()->store_id, 403);

        $discount->delete();

        return redirect()->back()->with('success', 'Diskon berhasil dihapus');
    }

    /**
     * Toggle discount active status
     */
    public function toggleStatus(Request $request, Discount $discount)
    {
        abort_unless($discount->store_id === $request->user()->store_id, 403);

        $discount->update(['is_active' => !$discount->is_active]);

        return redirect()->back()->with('success', 'Status diskon berhasil diubah');
    }
}
