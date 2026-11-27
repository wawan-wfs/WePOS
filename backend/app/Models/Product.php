<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'store_id',
        'category_id',
        'name',
        'slug',
        'sku',
        'barcode',
        'description',
        'image',
        'price',
        'cost_price',
        'unit',
        'track_stock',
        'stock_quantity',
        'low_stock_threshold',
        'is_active',
        'is_featured',
        'has_variants',
        'has_modifiers',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'cost_price' => 'decimal:2',
        'track_stock' => 'boolean',
        'warehouse_tracking'=>'boolean',
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
        'has_variants' => 'boolean',
        'has_modifiers' => 'boolean',
    ];

    protected $appends = ['formatted_price', 'is_low_stock'];

    private bool $warehouseWrite=false;

    public function enableWarehouseTracking(): void
    {
        if(!\Illuminate\Support\Facades\DB::transactionLevel()||!\Illuminate\Support\Facades\DB::table('warehouse_stock_profiles')->where('product_id',$this->id)->where('store_id',$this->store_id)->exists())throw new \LogicException('Missing warehouse profile');
        $this->warehouseWrite=true;
        try{$this->forceFill(['warehouse_tracking'=>true])->save();}finally{$this->warehouseWrite=false;}
    }

    public function saveWarehouseAggregate(int $quantity): void
    {
        if($this->warehouse_tracking&&!\Illuminate\Support\Facades\DB::transactionLevel())throw new \LogicException('Warehouse aggregate transaction required');
        $this->warehouseWrite=true;
        try{$this->forceFill(['stock_quantity'=>$quantity])->save();}finally{$this->warehouseWrite=false;}
    }

    protected static function boot()
    {
        parent::boot();

        static::updating(function($product){
            if(!$product->isDirty(['store_id','stock_mode','track_stock','warehouse_tracking','stock_quantity']))return;
            if(\Illuminate\Support\Facades\DB::table('inventory_gl_profiles')->where('product_id',$product->id)->exists()&&($product->isDirty(['store_id','stock_mode','track_stock'])||($product->isDirty('stock_quantity')&&!$product->warehouseWrite)))
                throw new \App\Services\OrderException('Profil GL aktif; perubahan stok harus melalui ledger.',409);
            $current=static::withTrashed()->whereKey($product->id)->first(['warehouse_tracking']);
            if($current?->warehouse_tracking&&!$product->getOriginal('warehouse_tracking'))throw new \App\Services\OrderException('Profil lokasi berubah. Muat ulang.',409);
            if($product->getOriginal('warehouse_tracking') && ($product->isDirty(['store_id','stock_mode','track_stock','warehouse_tracking'])||($product->isDirty('stock_quantity')&&!$product->warehouseWrite)))
                throw new \App\Services\OrderException('Perubahan stok lokasi harus melalui ledger.',409);
            if($product->isDirty('warehouse_tracking')&&!$product->warehouseWrite)throw new \App\Services\OrderException('Aktivasi lokasi harus melalui service.',409);
        });
        static::deleting(function($product){if(\Illuminate\Support\Facades\DB::table('inventory_gl_profiles')->where('product_id',$product->id)->exists())throw new \App\Services\OrderException('Histori inventory GL harus dipertahankan.',409);if(static::withTrashed()->whereKey($product->id)->where('warehouse_tracking',true)->exists())throw new \App\Services\OrderException('Arsipkan produk lokasi; histori tidak boleh dihapus.',409);});
        static::creating(function ($product) {
            if (empty($product->slug)) {
                $product->slug = static::uniqueSlug((int) $product->store_id, $product->name);
            }
            if (empty($product->sku)) {
                $product->sku = strtoupper(Str::random(8));
            }
        });
    }

    /**
     * A slug that is unique within the store (name, name-2, name-3, …) — includes soft-deleted rows
     * because the (store_id, slug) unique index does too.
     */
    public static function uniqueSlug(int $storeId, string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'produk';
        $slug = $base;
        $i = 2;

        while (static::withTrashed()->where('store_id', $storeId)->where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }

    /**
     * Store relationship
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Category relationship
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Variants relationship
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /**
     * Modifiers relationship
     */
    public function modifiers(): BelongsToMany
    {
        return $this->belongsToMany(Modifier::class, 'product_modifier');
    }

    /**
     * Taxes relationship
     */
    public function taxes(): BelongsToMany
    {
        return $this->belongsToMany(Tax::class, 'product_tax');
    }

    /**
     * Stock ledgers relationship
     */
    public function stockLedgers(): HasMany
    {
        return $this->hasMany(StockLedger::class);
    }

    /**
     * Order items relationship (for reports)
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Formatted price accessor
     */
    public function getFormattedPriceAttribute(): string
    {
        return 'Rp ' . number_format($this->price, 0, ',', '.');
    }

    /**
     * Check if stock is low
     */
    public function getIsLowStockAttribute(): bool
    {
        return $this->track_stock && $this->stock_quantity <= $this->low_stock_threshold;
    }

    /**
     * Calculate profit margin
     */
    public function getProfitMarginAttribute(): ?float
    {
        if (!$this->cost_price || $this->cost_price == 0) {
            return null;
        }
        return (($this->price - $this->cost_price) / $this->price) * 100;
    }

    /**
     * Adjust stock
     */
    public function adjustStock(
        int $quantity,
        string $type,
        ?string $notes = null,
        ?int $userId = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?int $warehouseId = null,
        ?int $originalWarehouseId = null,
    ): StockLedger {
        if ($this->stock_mode === 'variant') throw new \App\Services\OrderException('Gunakan mutasi stok per varian.',409);
        if($warehouseId!==null&&!$this->warehouse_tracking)throw new \App\Services\OrderException('Produk belum dilacak per lokasi.',409);
        \App\Services\InventoryGl::guardMove($this,0,$type,$referenceType);
        $before = (int) $this->stock_quantity;
        if($this->warehouse_tracking){
            $locked=static::where('store_id',$this->store_id)->whereKey($this->id)->lockForUpdate()->firstOrFail();
            if(!\Illuminate\Support\Facades\DB::transactionLevel()||(int)$locked->stock_quantity!==$before)throw new \App\Services\OrderException('Saldo lokasi berubah.',409);
        }
        $this->saveWarehouseAggregate($before+$quantity);

        $ledger=StockLedger::create([
            'store_id' => $this->store_id,
            'product_id' => $this->id,
            'user_id' => $userId ?? auth()->id(),
            'type' => $type,
            'quantity' => $quantity,
            'quantity_before' => $before,
            'quantity_after' => $this->stock_quantity,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'notes' => $notes,
        ]);
        if($this->warehouse_tracking)app(\App\Services\WarehouseStock::class)->postDefault($this,0,$ledger,$before,$warehouseId,$originalWarehouseId);
        return $ledger;
    }

    /**
     * Scope for active products
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for featured products
     */
    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    /**
     * Scope for low stock
     */
    public function scopeLowStock($query)
    {
        return $query->where('track_stock', true)
            ->whereRaw('stock_quantity <= low_stock_threshold');
    }

    /**
     * Search scope
     */
    public function scopeSearch($query, string $search)
    {
        return $query->where(function ($q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")
                ->orWhere('barcode', 'like', "%{$search}%");
        });
    }
}
