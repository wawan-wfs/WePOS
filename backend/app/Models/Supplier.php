<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id',
        'name',
        'code',
        'contact_person',
        'phone',
        'email',
        'address',
        'notes',
        'category',
        'is_active',
        'total_orders',
        'total_value',
        'last_order_date',
    ];

    protected $casts = [
        'total_value' => 'decimal:2',
        'last_order_date' => 'date',
    ];

    /**
     * Store relationship
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Purchase orders relationship
     */
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    /**
     * Scope for active suppliers
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Update stats after a purchase order
     */
    public function updateStats(): void
    {
        $this->total_orders = $this->purchaseOrders()->count();
        $this->total_value = $this->purchaseOrders()->where('status', 'received')->sum('total');
        $this->last_order_date = $this->purchaseOrders()->latest('order_date')->value('order_date');
        $this->save();
    }
}
