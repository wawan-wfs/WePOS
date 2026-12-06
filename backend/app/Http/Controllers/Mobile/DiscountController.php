<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Discount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DiscountController
{
    public function index(Request $request): JsonResponse
    {
        $store = $request->user()->store;

        $discounts = Discount::where('store_id', $store->id)
            ->active()
            ->valid()
            ->where(function ($query) {
                $query->whereNull('usage_limit')
                    ->orWhereColumn('usage_count', '<', 'usage_limit');
            })
            ->orderBy('name')
            ->get()
            ->map(fn (Discount $discount) => $this->serialize($discount))
            ->values();

        return response()->json([
            'data' => $discounts,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function validateVoucher(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'subtotal' => ['required', 'numeric', 'min:0'],
        ]);

        $store = $request->user()->store;
        $code = strtolower(trim($validated['code']));
        $subtotal = (float) $validated['subtotal'];

        $discount = Discount::where('store_id', $store->id)
            ->whereRaw('LOWER(code) = ?', [$code])
            ->first();

        if (! $discount) {
            return response()->json([
                'message' => 'Kode voucher tidak ditemukan.',
            ], 422)->header('Cache-Control', 'no-store, private');
        }

        if ($reason = $discount->invalidReason($subtotal)) {
            return response()->json([
                'message' => $reason,
            ], 422)->header('Cache-Control', 'no-store, private');
        }

        return response()->json([
            'data' => [
                ...$this->serialize($discount),
                'discount_amount' => (float) $discount->calculateDiscount($subtotal),
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(Discount $discount): array
    {
        return [
            'id' => $discount->id,
            'name' => $discount->name,
            'code' => $discount->code,
            'type' => $discount->type,
            'rule_type' => $discount->rule_type ?? 'voucher',
            'auto_apply' => (bool) $discount->auto_apply,
            'value' => (float) $discount->value,
            'min_order_amount' => $discount->min_order !== null ? (float) $discount->min_order : null,
            'max_discount' => $discount->max_discount !== null ? (float) $discount->max_discount : null,
            'schedule_days' => $discount->schedule_days,
            'start_time' => $discount->start_time,
            'end_time' => $discount->end_time,
            'buy_qty' => $discount->buy_qty,
            'get_qty' => $discount->get_qty,
            'valid_until' => $discount->end_date?->endOfDay()->toIso8601String(),
        ];
    }
}
