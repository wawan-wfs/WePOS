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
        'address',
        'notes',
        'total_transactions',
        'total_spent',
        'loyalty_points',
    ];

    protected $casts = [
        'total_spent' => 'decimal:2',
    ];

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
        if ($this->loyalty_points < $points) {
            return false;
        }
        $this->decrement('loyalty_points', $points);
        return true;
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
