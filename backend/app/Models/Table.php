<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Table extends Model
{
    use BelongsToStore;
    use HasFactory;

    protected $table = 'restaurant_tables';

    protected $fillable = [
        'store_id',
        'name',
        'capacity',
        'zone',
        'status',
        'order_token',
        'position_x',
        'position_y',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $table) {
            $table->order_token ??= Str::random(40);
        });
    }

    public function getRouteKeyName(): string
    {
        // Staff routes use the id; the public self-order routes bind on the token.
        return 'id';
    }

    /**
     * Find a table by its public self-order token.
     */
    public static function findByToken(string $token): ?self
    {
        return static::withoutGlobalScope('store')->where('order_token', $token)->first();
    }

    /**
     * Store relationship
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Reservations relationship
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * Active orders
     */
    public function activeOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'table_number', 'name')
            ->whereIn('status', ['pending', 'processing', 'ready']);
    }

    /**
     * Scope for active tables
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for available tables
     */
    public function scopeAvailable($query)
    {
        return $query->where('status', 'available');
    }

    /**
     * Check if table is occupied
     */
    public function isOccupied(): bool
    {
        return $this->status === 'occupied';
    }

    /**
     * Set status to occupied
     */
    public function occupy(): void
    {
        $this->update(['status' => 'occupied']);
    }

    /**
     * Set status to available
     */
    public function release(): void
    {
        $this->update(['status' => 'available']);
    }
}
