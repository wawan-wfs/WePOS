<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Ingredient extends Model
{
    use BelongsToStore;
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'store_id',
        'name',
        'sku',
        'unit',
        'stock_quantity',
        'low_stock_threshold',
        'cost_per_unit',
        'is_active',
    ];

    protected $casts = [
        'stock_quantity' => 'decimal:3',
        'low_stock_threshold' => 'decimal:3',
        'cost_per_unit' => 'decimal:4',
        'is_active' => 'boolean',
    ];

    protected $appends = ['is_low_stock'];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function ledgers(): HasMany
    {
        return $this->hasMany(IngredientLedger::class);
    }

    public function recipes(): HasMany
    {
        return $this->hasMany(ProductRecipe::class);
    }

    public function getIsLowStockAttribute(): bool
    {
        return (float) $this->stock_quantity <= (float) $this->low_stock_threshold;
    }

    /**
     * Adjust ingredient stock and record an immutable audit ledger row.
     */
    public function adjustStock(
        float $quantity,
        string $type,
        ?string $notes = null,
        ?int $userId = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?float $unitCost = null,
    ): IngredientLedger {
        $before = round((float) $this->stock_quantity, 3);
        $after = round($before + $quantity, 3);
        $this->stock_quantity = $after;
        $this->save();

        return IngredientLedger::create([
            'store_id' => $this->store_id,
            'ingredient_id' => $this->id,
            'user_id' => $userId ?? auth()->id(),
            'type' => $type,
            'quantity' => round($quantity, 3),
            'quantity_before' => $before,
            'quantity_after' => $after,
            'unit_cost' => $unitCost ?? (float) $this->cost_per_unit,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'notes' => $notes,
        ]);
    }
}
