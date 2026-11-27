<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use App\Services\OrderException;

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

    public function receiptBatches(): HasMany
    {
        return $this->hasMany(PurchaseReceiptBatch::class);
    }

    /**
     * Generate PO number
     */
    public static function generatePoNumber(int $storeId): string
    {
        if (DB::transactionLevel()<1) throw new \LogicException('PO numbering requires transaction.');
        $day=now()->format('Ymd');
        $claimed=DB::table('purchase_order_sequences')->insertOrIgnore(['day'=>$day,'last_number'=>0]);
        $row=DB::table('purchase_order_sequences')->where('day',$day)->lockForUpdate()->first();
        if (!$row) throw new \LogicException('PO sequence unavailable.');
        $number=(int)$row->last_number;
        if ($claimed) $number=max($number,self::where('po_number','like','PO-'.$day.'-%')->count());
        do {
            $value=sprintf('PO-%s-%03d',$day,++$number);
        }while(self::where('po_number',$value)->lockForUpdate()->first(['id']));
        DB::table('purchase_order_sequences')->where('day',$day)->update(['last_number'=>$number]);
        return $value;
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
    public function markReceived(?int $userId = null): bool
    {
        return DB::transaction(function () use ($userId) {
            // Claim with a single conditional write, not a stale Eloquent status.
            $changed = self::whereKey($this->id)->where('store_id', $this->store_id)
                ->whereIn('status', ['pending', 'ordered', 'partial'])
                ->update(['status'=>'received','received_date'=>now()]);
            $current = self::whereKey($this->id)->where('store_id', $this->store_id)->lockForUpdate()->firstOrFail();
            if (!$changed) {
                if ($current->status === 'received') {
                    $this->refresh();
                    return false;
                }
                throw new OrderException('PO tidak dapat diterima pada status saat ini.',409);
            }
            if(DB::table('purchase_receipt_batches')->where('store_id',$current->store_id)->where('purchase_order_id',$current->id)->exists())
                throw new OrderException('Lanjutkan PO ini melalui penerimaan per baris.',409);
            $items = $current->items()->orderBy('product_id')->orderBy('variant_id')->orderBy('id')->lockForUpdate()->get();
            $supplier = Supplier::where('store_id',$current->store_id)->whereKey($current->supplier_id)->lockForUpdate()->first();
            if (!$supplier || $items->isEmpty()) {
                throw new OrderException('Supplier atau isi PO tidak valid.',409);
            }
            $actor=User::where('store_id',$current->store_id)->whereKey($userId??$current->user_id)->first();
            if(!$actor||!$actor->is_active)throw new OrderException('Operator penerimaan tidak aktif.',403);
            foreach ($items as $item) {
                $product = Product::where('store_id',$current->store_id)->whereKey($item->product_id)->lockForUpdate()->first();
                if (!$product || $item->quantity < 1 || $item->received_quantity < 0 ||
                    $item->received_quantity > $item->quantity) {
                    throw new OrderException('Produk atau kuantitas PO tidak konsisten.',409);
                }
                $remaining = (int)$item->quantity - (int)$item->received_quantity;
                if ($remaining > 0) {
                    if(\App\Services\VariantStock::isVariant($product)){
                        if(!$item->variant_id)throw new OrderException('PO tidak memiliki alokasi varian.',409);
                        $variant=$product->variants()->whereKey($item->variant_id)->where('is_active',true)->lockForUpdate()->first();
                        if(!$variant)throw new OrderException('Varian PO tidak aktif atau tidak valid.',409);
                        app(\App\Services\VariantStock::class)->move($product,(int)$variant->id,$remaining,'in',$actor,
                            'Penerimaan '.$current->po_number,'purchase_order',$current->id,null,(string)$item->unit_price);
                        // Latest purchase cost per variant; no inferred weighted-average or COGS.
                        $variant->forceFill(['cost_price'=>$item->unit_price])->save();
                    }else{
                        if($item->variant_id)throw new OrderException('Mode stok PO berubah.',409);
                        if($product->track_stock){
                            if((int)$product->stock_quantity>\App\Services\StockArithmetic::MAX-$remaining)
                                throw new OrderException('Stok melampaui batas.',409);
                            $product->adjustStock($remaining,'in',"Penerimaan {$current->po_number}",
                                $actor->id,'purchase_order',$current->id);
                        }
                        if((float)$item->unit_price>0)$product->update(['cost_price'=>$item->unit_price]);
                    }
                    $item->update(['received_quantity'=>$item->quantity]);
                }
            }
            $supplier->updateStats();
            $this->refresh();
            return true;
        },3);
    }
}
