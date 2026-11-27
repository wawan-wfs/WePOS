<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductVariant extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'name',
        'sku',
        'barcode',
        'price',
        'cost_price',
        'stock_quantity',
        'attributes',
        'is_active',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'cost_price' => 'decimal:2',
        'attributes' => 'array',
        'modifier_group_ids'=>'array',
        'modifier_option_ids'=>'array',
        'is_active' => 'boolean',
    ];

    private bool $warehouseWrite=false;

    public function saveStockBalance(int $quantity,int $revision): void
    {
        $this->warehouseWrite=true;
        try{$this->forceFill(['stock_quantity'=>$quantity,'stock_revision'=>$revision])->save();}finally{$this->warehouseWrite=false;}
    }

    protected static function booted(): void
    {
        static::updating(function($v){
            if($v->isDirty(['product_id','stock_quantity','stock_revision'])&&!$v->warehouseWrite&&\Illuminate\Support\Facades\DB::table('inventory_gl_profiles')->where('product_id',$v->getOriginal('product_id'))->where('variant_key',$v->id)->exists())
                throw new \App\Services\OrderException('Saldo varian GL harus melalui ledger.',409);
            if($v->isDirty(['product_id','stock_quantity','stock_revision'])&&!$v->warehouseWrite&&Product::withTrashed()->whereKey($v->getOriginal('product_id'))->where('warehouse_tracking',true)->exists())
                throw new \App\Services\OrderException('Saldo varian lokasi harus melalui ledger.',409);
        });
        static::creating(function($v){if((int)$v->stock_quantity!==0&&Product::whereKey($v->product_id)->where('warehouse_tracking',true)->exists())throw new \App\Services\OrderException('Varian lokasi baru harus kosong.',409);});
        static::deleting(function($v){if(\Illuminate\Support\Facades\DB::table('inventory_gl_profiles')->where('product_id',$v->product_id)->where('variant_key',$v->id)->exists())throw new \App\Services\OrderException('Histori varian GL harus dipertahankan.',409);if(Product::withTrashed()->whereKey($v->product_id)->where('warehouse_tracking',true)->exists())throw new \App\Services\OrderException('Arsipkan varian lokasi.',409);});
    }

    /**
     * Product relationship
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Formatted price accessor
     */
    public function getFormattedPriceAttribute(): string
    {
        return 'Rp ' . number_format($this->price, 0, ',', '.');
    }

    /**
     * Full name with attributes
     */
    public function getFullNameAttribute(): string
    {
        $attributes = $this->attributes ?? [];
        if (empty($attributes)) {
            return $this->name;
        }
        return $this->name . ' (' . implode(', ', array_values($attributes)) . ')';
    }
}
