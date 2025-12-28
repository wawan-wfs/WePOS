<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id',
        'supplier_id',
        'user_id',
        'po_number',
        'status',
        'total',
        'order_date',
        'expected_date',
        'received_date',
        'notes',
    ];

    protected $casts = [
        'total' => 'decimal:2',
        'order_date' => 'date',
        'expected_date' => 'date',
        'received_date' => 'date',
    ];

    /**
     * Store relationship
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Supplier relationship
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * User relationship
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Items relationship
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    /**
     * Generate PO number
     */
    public static function generatePoNumber(int $storeId): string
    {
        $date = now()->format('Ymd');
        $count = self::where('store_id', $storeId)
            ->whereDate('created_at', today())
            ->count() + 1;

        return sprintf('PO-%s-%03d', $date, $count);
    }

    /**
     * Calculate total from items
     */
    public function calculateTotal(): void
    {
        $this->total = $this->items()->sum('subtotal');
        $this->save();
    }

    /**
     * Mark as received
     */
    public function markReceived(): void
    {
        $this->update([
            'status' => 'received',
            'received_date' => now(),
        ]);

        // Update inventory
        foreach ($this->items as $item) {
            $item->product->increment('stock_quantity', $item->quantity);
            $item->update(['received_quantity' => $item->quantity]);
        }

        // Update supplier stats
        $this->supplier->updateStats();
    }
}
