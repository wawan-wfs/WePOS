<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'store_id',
        'name',
        'phone',
        'email',
        'birthday',
        'address',
        'notes',
        'total_transactions',
        'total_spent',
        'loyalty_points',
    ];

    protected $casts = [
        'total_spent' => 'decimal:2',
        'birthday' => 'date:Y-m-d',
    ];

    /**
     * Loyalty tier derived from points: bronze < 1.000 ≤ silver < 5.000 ≤ gold < 10.000 ≤ platinum.
     */
    public function getTierAttribute(): string
    {
        $points = (int) $this->loyalty_points;

        return match (true) {
            $points >= 10000 => 'platinum',
            $points >= 5000 => 'gold',
            $points >= 1000 => 'silver',
            default => 'bronze',
        };
    }

    /**
     * Record a completed purchase: bumps transaction stats and earns loyalty points
     * (1 point per `loyalty_idr_per_point` rupiah, store setting; 0 disables earning).
     */
    public function recordPurchase(float $total, ?Store $store = null): int
    {
        $this->increment('total_transactions');
        $this->increment('total_spent', $total);

        $idrPerPoint = (int) (($store?->settings['loyalty_idr_per_point'] ?? 1000));
        $earned = $idrPerPoint > 0 ? (int) floor($total / $idrPerPoint) : 0;
        if ($earned > 0) {
            $this->increment('loyalty_points', $earned);
        }

        return $earned;
    }

    /**
     * Reverse a purchase (refund): lowers stats and takes back the points that purchase earned.
     */
    public function reversePurchase(float $total, ?Store $store = null): void
    {
        $this->total_transactions = max(0, (int) $this->total_transactions - 1);
        $this->total_spent = max(0, (float) $this->total_spent - $total);

        $idrPerPoint = (int) (($store?->settings['loyalty_idr_per_point'] ?? 1000));
        $earned = $idrPerPoint > 0 ? (int) floor($total / $idrPerPoint) : 0;
        $this->loyalty_points = max(0, (int) $this->loyalty_points - $earned);
        $this->save();
    }

    /**
     * Store relationship
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Orders relationship
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Add loyalty points
     */
    public function addPoints(int $points): void
    {
        $this->increment('loyalty_points', $points);
    }

    /**
     * Redeem loyalty points
     */
    public function redeemPoints(int $points): bool
    {
        if($points<=0)return false;
        $ok=static::whereKey($this->id)->where('store_id',$this->store_id)->where('loyalty_points','>=',$points)->decrement('loyalty_points',$points)===1;
        if($ok)$this->refresh();
        return $ok;
    }

    /**
     * Average order value accessor
     */
    public function getAverageOrderValueAttribute(): float
    {
        if ($this->total_transactions == 0) {
            return 0;
        }
        return $this->total_spent / $this->total_transactions;
    }

    /**
     * Scope search
     */
    public function scopeSearch($query, string $search)
    {
        return $query->where(function ($q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%");
        });
    }
}
