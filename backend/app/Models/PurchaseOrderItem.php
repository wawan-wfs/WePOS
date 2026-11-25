<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'purchase_order_id',
        'product_id',
        'variant_id',
        'quantity',
        'unit_price',
        'subtotal',
        'received_quantity',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'subtotal' => 'decimal:2',
    ];

    /**
     * Purchase order relationship
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * Product relationship
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class,'variant_id');
    }

    /**
     * Calculate subtotal before save
     */
    protected static function boot()
    {
        parent::boot();

        static::saving(function ($item) {
            if (!$item->isDirty('subtotal') && (!$item->exists || $item->isDirty(['quantity','unit_price']))) {
                $item->subtotal = $item->quantity * $item->unit_price;
            }
        });
    }
}
