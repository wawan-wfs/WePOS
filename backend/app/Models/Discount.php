<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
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
        'value',
        'min_order',
        'max_discount',
        'start_date',
        'end_date',
        'usage_count',
        'usage_limit',
        'is_active',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'min_order' => 'decimal:2',
        'max_discount' => 'decimal:2',
        'start_date' => 'date',
        'end_date' => 'date',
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
     * Dates are inclusive: usable from the start of `start_date` through the end of `end_date`.
     */
    public function invalidReason(float $subtotal): ?string
    {
        if (!$this->is_active) {
            return 'Voucher tidak aktif.';
        }

        if ($this->start_date && now()->lt($this->start_date->copy()->startOfDay())) {
            return 'Voucher belum aktif.';
        }

        if ($this->end_date && now()->gt($this->end_date->copy()->endOfDay())) {
            return 'Voucher sudah kadaluarsa.';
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
