<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Discount extends Model
{
    use BelongsToStore;
    use HasFactory;

    protected $fillable = [
        'store_id',
        'name',
        'code',
        'type',
        'rule_type',
        'auto_apply',
        'value',
        'min_order',
        'max_discount',
        'start_date',
        'end_date',
        'schedule_days',
        'start_time',
        'end_time',
        'buy_qty',
        'get_qty',
        'target_product_ids',
        'target_category_ids',
        'usage_count',
        'usage_limit',
        'is_active',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'min_order' => 'decimal:2',
        'max_discount' => 'decimal:2',
        'auto_apply' => 'boolean',
        'start_date' => 'date',
        'end_date' => 'date',
        'schedule_days' => 'array',
        'buy_qty' => 'integer',
        'get_qty' => 'integer',
        'target_product_ids' => 'array',
        'target_category_ids' => 'array',
        'is_active' => 'boolean',
    ];

    /**
     * Store relationship
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Reason this discount can't be applied to `$subtotal`, or null when it can.
     * Dates are inclusive; schedule_days (0=Sun..6=Sat) and start_time..end_time restrict Happy Hour windows.
     */
    public function invalidReason(float $subtotal, ?Carbon $at = null): ?string
    {
        $now = $at ?? now();

        if (!$this->is_active) {
            return 'Voucher tidak aktif.';
        }

        if ($this->start_date && $now->lt($this->start_date->copy()->startOfDay())) {
            return 'Voucher belum aktif.';
        }

        if ($this->end_date && $now->gt($this->end_date->copy()->endOfDay())) {
            return 'Voucher sudah kadaluarsa.';
        }

        $days = array_values(array_filter(array_map('intval', $this->schedule_days ?? []), fn ($d) => $d >= 0 && $d <= 6));
        if (!empty($days) && !in_array((int) $now->dayOfWeek, $days, true)) {
            return 'Promo tidak berlaku pada hari ini.';
        }

        if ($this->start_time && $this->end_time) {
            $hhmm = $now->format('H:i');
            $start = $this->start_time;
            $end = $this->end_time;
            $inWindow = $start <= $end
                ? ($hhmm >= $start && $hhmm <= $end)
                : ($hhmm >= $start || $hhmm <= $end);
            if (!$inWindow) {
                return "Promo hanya berlaku pukul {$start}–{$end}.";
            }
        }

        if ($this->usage_limit !== null && $this->usage_count >= $this->usage_limit) {
            return 'Voucher sudah mencapai batas penggunaan.';
        }

        if ($this->min_order && $subtotal < (float) $this->min_order) {
            return 'Minimum pembelian Rp '.number_format((float) $this->min_order, 0, ',', '.').' untuk menggunakan voucher ini.';
        }

        return null;
    }

    /**
     * Check if discount is valid for given subtotal
     */
    public function isValidFor(float $subtotal): bool
    {
        return $this->invalidReason($subtotal) === null;
    }

    /**
     * Calculate discount across priced cart lines, supporting BOGO, target products/categories,
     * percentage, and fixed discounts.
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function calculateForLines(array $lines, float $subtotal): float
    {
        $productIds = array_map('intval', $this->target_product_ids ?? []);
        $categoryIds = array_map('intval', $this->target_category_ids ?? []);
        $hasTargets = !empty($productIds) || !empty($categoryIds);

        $matching = array_values(array_filter($lines, function (array $line) use ($hasTargets, $productIds, $categoryIds) {
            if (!$hasTargets) {
                return true;
            }
            $product = $line['product'] ?? null;
            $pid = (int) ($product?->id ?? $line['product_id'] ?? 0);
            $cid = (int) ($product?->category_id ?? 0);

            return (!empty($productIds) && in_array($pid, $productIds, true))
                || (!empty($categoryIds) && in_array($cid, $categoryIds, true));
        }));

        if (empty($matching)) {
            return 0.0;
        }

        if ($this->rule_type === 'bogo' && ($this->buy_qty ?? 0) > 0 && ($this->get_qty ?? 0) > 0) {
            $unitPrices = [];
            foreach ($matching as $line) {
                $qty = max(0, (int) ($line['quantity'] ?? 0));
                $unit = $qty > 0
                    ? ((float) ($line['subtotal'] ?? 0) / $qty)
                    : ((float) ($line['unit_price'] ?? 0) + array_sum(array_column($line['modifiers'] ?? [], 'price')));
                for ($i = 0; $i < $qty; $i++) {
                    $unitPrices[] = max(0.0, $unit);
                }
            }

            $groupSize = (int) $this->buy_qty + (int) $this->get_qty;
            $freeGroups = intdiv(count($unitPrices), $groupSize);
            $freeUnits = $freeGroups * (int) $this->get_qty;
            if ($freeUnits <= 0) {
                return 0.0;
            }

            sort($unitPrices);
            $discount = array_sum(array_slice($unitPrices, 0, $freeUnits));
            if ($this->max_discount !== null && (float) $this->max_discount > 0) {
                $discount = min($discount, (float) $this->max_discount);
            }

            return round(min($discount, $subtotal));
        }

        $matchingSubtotal = array_reduce(
            $matching,
            fn (float $carry, array $line) => $carry + (float) ($line['subtotal'] ?? 0),
            0.0
        );

        return min($this->calculateDiscount($matchingSubtotal), round($subtotal));
    }

    /**
     * Calculate discount amount for given subtotal (never more than the subtotal)
     */
    public function calculateDiscount(float $subtotal): float
    {
        if ($this->type === 'percentage') {
            $discount = $subtotal * ((float) $this->value / 100);
            if ($this->max_discount !== null && (float) $this->max_discount > 0) {
                $discount = min($discount, (float) $this->max_discount);
            }
        } else {
            $discount = (float) $this->value;
        }

        return round(min($discount, $subtotal));
    }

    /**
     * Increment usage count
     */
    public function incrementUsage(): void
    {
        $this->increment('usage_count');
    }

    /**
     * Scope for active discounts
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for valid discounts (within date range)
     */
    public function scopeValid($query)
    {
        $today = today()->toDateString();

        return $query->where(function ($q) use ($today) {
            $q->whereNull('start_date')->orWhereDate('start_date', '<=', $today);
        })->where(function ($q) use ($today) {
            $q->whereNull('end_date')->orWhereDate('end_date', '>=', $today);
        });
    }
}
