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
     * Receive all remaining PO lines at once. Idempotent.
     */
    public function markReceived(?int $userId = null): void
    {
        $this->receiveItems(null, $userId);
    }

    /**
     * Receive full or partial quantities (`[po_item_id => qty_now]`), book stock,
     * and update weighted average product cost_price.
     *
     * @param  array<int, int>|null  $receivedMap
     */
    public function receiveItems(?array $receivedMap = null, ?int $userId = null): void
    {
        \DB::transaction(function () use ($receivedMap, $userId) {
            $po = self::lockForUpdate()->findOrFail($this->id);
            if (in_array($po->status, ['received', 'cancelled'], true)) {
                return;
            }

            $receivedAny = false;
            $items = $po->items()->get();

            foreach ($items as $item) {
                $remaining = max(0, (int) $item->quantity - (int) $item->received_quantity);
                if ($remaining <= 0) {
                    continue;
                }

                $qtyNow = $receivedMap === null
                    ? $remaining
                    : min($remaining, max(0, (int) ($receivedMap[$item->id] ?? 0)));

                if ($qtyNow <= 0) {
                    continue;
                }

                $receivedAny = true;
                $product = Product::lockForUpdate()->find($item->product_id);
                if ($product) {
                    $unitCost = (float) $item->unit_price;
                    $currentStock = max(0, (int) $product->stock_quantity);
                    $currentCost = (float) ($product->cost_price ?? 0);

                    if ($product->track_stock) {
                        $product->adjustStock(
                            $qtyNow,
                            'in',
                            "Penerimaan {$po->po_number}",
                            $userId ?? $po->user_id,
                            'purchase_order',
                            $po->id
                        );
                    }

                    if ($unitCost > 0) {
                        $newCost = ($currentStock > 0 && $currentCost > 0)
                            ? round((($currentStock * $currentCost) + ($qtyNow * $unitCost)) / ($currentStock + $qtyNow), 2)
                            : round($unitCost, 2);
                        $product->update(['cost_price' => $newCost]);
                    }
                }

                $item->update([
                    'received_quantity' => (int) $item->received_quantity + $qtyNow,
                ]);
            }

            $freshItems = $po->items()->get();
            $allReceived = $freshItems->every(fn ($i) => (int) $i->received_quantity >= (int) $i->quantity);

            if ($allReceived) {
                $po->update([
                    'status' => 'received',
                    'received_date' => now(),
                ]);
            } elseif ($receivedAny) {
                $po->update(['status' => 'partial']);
            }

            $po->supplier?->updateStats();
        });

        $this->refresh();
    }
}
