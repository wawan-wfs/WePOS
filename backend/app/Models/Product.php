<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Product extends Model
{
    use BelongsToStore;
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
        'kitchen_station',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'cost_price' => 'decimal:2',
        'track_stock' => 'boolean',
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
        'has_variants' => 'boolean',
        'has_modifiers' => 'boolean',
    ];

    protected $appends = ['formatted_price', 'is_low_stock'];

    protected static function boot()
    {
        parent::boot();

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
     * Per-channel pricing overrides (GoFood / GrabFood / ShopeeFood).
     */
    public function channelPrices(): HasMany
    {
        return $this->hasMany(ProductChannelPrice::class);
    }

    /**
     * BOM / ingredient recipes relationship
     */
    public function recipes(): HasMany
    {
        return $this->hasMany(ProductRecipe::class);
    }

    /**
     * Compute HPP/COGS from active BOM recipes when configured (preferring variant-specific lines).
     */
    public function bomCost(?int $variantId = null): ?float
    {
        $rows = $this->recipes()->with('ingredient')->get();
        if ($rows->isEmpty()) {
            return null;
        }

        $selected = $variantId
            ? $rows->where('variant_id', $variantId)
            : collect();

        if ($selected->isEmpty()) {
            $selected = $rows->whereNull('variant_id');
        }

        if ($selected->isEmpty()) {
            return null;
        }

        $total = 0.0;
        foreach ($selected as $line) {
            if ($line->ingredient) {
                $total += (float) $line->quantity * (float) $line->ingredient->cost_per_unit;
            }
        }

        return round($total, 2);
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
        return 'Rp ' . number_format((float) $this->price, 0, ',', '.');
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
    ): StockLedger {
        $before = (int) $this->stock_quantity;
        $this->stock_quantity = $before + $quantity;
        $this->save();

        return StockLedger::create([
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
