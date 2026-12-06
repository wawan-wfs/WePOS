<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use BelongsToStore;
    use HasFactory;
    use SoftDeletes;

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
        'status',
        'is_active',
        'total_orders',
        'total_value',
        'last_order_date',
    ];

    protected $casts = [
        'total_value' => 'decimal:2',
        'last_order_date' => 'date',
        'is_active' => 'boolean',
    ];

    protected static function boot()
    {
        parent::boot();

        // `status` (active|inactive) is what the UI edits; keep legacy `is_active` in sync.
        static::saving(function (Supplier $supplier) {
            if ($supplier->isDirty('status')) {
                $supplier->is_active = $supplier->status === 'active';
            } elseif ($supplier->isDirty('is_active') && !$supplier->isDirty('status')) {
                $supplier->status = $supplier->is_active ? 'active' : 'inactive';
            }
        });
    }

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
        return $query->where('status', 'active');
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
