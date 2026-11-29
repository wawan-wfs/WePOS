<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    use BelongsToStore;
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
     * Mark as received: books every line into stock (ledger entry of type `in`),
     * refreshes the product's latest cost price and the supplier stats.
     * Idempotent — receiving twice does nothing.
     */
    public function markReceived(?int $userId = null): void
    {
        if ($this->status === 'received') {
            return;
        }

        \DB::transaction(function () use ($userId) {
            $this->update([
                'status' => 'received',
                'received_date' => now(),
            ]);

            foreach ($this->items()->with('product')->get() as $item) {
                $remaining = max(0, (int) $item->quantity - (int) $item->received_quantity);
                $product = $item->product;

                if ($product && $remaining > 0) {
                    if ($product->track_stock) {
                        $product->adjustStock($remaining, 'in', "Penerimaan {$this->po_number}", $userId ?? $this->user_id, 'purchase_order', $this->id);
                    }
                    if ((float) $item->unit_price > 0) {
                        $product->update(['cost_price' => $item->unit_price]);
                    }
                }

                $item->update(['received_quantity' => $item->quantity]);
            }

            $this->supplier?->updateStats();
        });
    }
}
