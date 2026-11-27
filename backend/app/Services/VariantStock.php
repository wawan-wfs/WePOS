<?php

namespace App\Services;

use App\Models\{OrderItem,Product,ProductVariant,PurchaseOrderItem,StockLedger,User};
use Illuminate\Support\Facades\DB;

final class VariantStock
{
    public static function isVariant(Product $p): bool{return $p->stock_mode==='variant';}
    public static function enabled(): bool{return (bool)config('mobile_checkout.variant_stock_enabled');}

    public function activate(Product $p,User $u): void
    {
        $this->assertTransaction($p,$u);
        if(!self::enabled()||$p->warehouse_tracking||self::isVariant($p)||!$p->track_stock||!$p->is_active||$p->stock_quantity!=0||
            !$p->variants()->where('is_active',true)->exists()||
            $p->variants()->where('stock_quantity','!=',0)->exists()||
            OrderItem::where('product_id',$p->id)->exists()||
            PurchaseOrderItem::where('product_id',$p->id)->exists()||
            StockLedger::where('product_id',$p->id)->exists())
            throw new OrderException('Mode varian hanya untuk produk baru, stok nol, tanpa riwayat transaksi.',409);
        $p->forceFill(['stock_mode'=>'variant','has_variants'=>true])->save();
    }

    public function assertAvailable(Product $p,array $variants,bool $lock): void
    {
        if(!self::enabled()||!$p->track_stock)throw new OrderException('Mode stok varian belum diizinkan.',409);
        $this->assertAggregate($p,$lock);
        foreach($variants as $id=>$qty){
            if(!$id)throw new OrderException('Varian wajib dipilih.');
            $v=$p->variants()->whereKey($id)->where('is_active',true)->when($lock,fn($q)=>$q->lockForUpdate())->first();
            if(!$v||$v->stock_quantity<$qty)throw new OrderException('Stok varian tidak mencukupi.');
        }
    }

    public function move(Product $p,int $variantId,int $delta,string $type,User $u,string $notes,
        ?string $referenceType=null,?int $referenceId=null,?int $expectedRevision=null,?string $unitCost=null,?int $warehouseId=null,?int $originalWarehouseId=null): StockLedger
    {
        $this->assertTransaction($p,$u);
        InventoryGl::guardMove($p,$variantId,$type,$referenceType);
        if($warehouseId!==null&&!$p->warehouse_tracking)throw new OrderException('Varian belum dilacak per lokasi.',409);
        if(!self::isVariant($p)||!$p->track_stock||(!self::enabled()&&$type!=='refund'))
            throw new OrderException('Mode stok varian tidak tersedia.',409);
        if(!in_array($type,['sale','refund','opname','in','out'],true))throw new OrderException('Jenis mutasi varian tidak valid.');
        $this->assertAggregate($p,true);
        $v=$p->variants()->whereKey($variantId)->lockForUpdate()->first();
        if(!$v||(!$v->is_active&&$type!=='refund'))throw new OrderException('Varian tidak aktif atau tidak valid.',409);
        if($expectedRevision!==null&&(int)$v->stock_revision!==$expectedRevision)
            throw new OrderException('Revisi stok varian berubah.',409);
        $before=(int)$p->stock_quantity;$variantBefore=(int)$v->stock_quantity;
        try{$next=StockArithmetic::move($before,$variantBefore,$delta,(int)$v->stock_revision);}
        catch(\InvalidArgumentException $e){throw new OrderException('Kuantitas stok varian di luar batas.',409);}
        $v->saveStockBalance($next['balance'],$next['revision']);
        $p->saveWarehouseAggregate($next['aggregate']);
        $ledger=StockLedger::create(['store_id'=>$u->store_id,'product_id'=>$p->id,'variant_id'=>$v->id,
            'user_id'=>$u->id,'type'=>$type,'quantity'=>$delta,'quantity_before'=>$before,'quantity_after'=>$next['aggregate'],
            'variant_quantity_before'=>$variantBefore,'variant_quantity_after'=>$next['balance'],'variant_stock_revision'=>$next['revision'],
            'unit_cost'=>$unitCost,'notes'=>$notes,'reference_type'=>$referenceType,'reference_id'=>$referenceId]);
        if($p->warehouse_tracking)app(WarehouseStock::class)->postDefault($p,$variantId,$ledger,$variantBefore,$warehouseId,$originalWarehouseId);
        return $ledger;
    }

    private function assertAggregate(Product $p,bool $lock): void
    {
        $rows=$p->variants()->orderBy('id')->when($lock,fn($q)=>$q->lockForUpdate())->get(['id','stock_quantity']);
        if((int)$rows->sum('stock_quantity')!==(int)$p->stock_quantity||$rows->contains(fn($v)=>$v->stock_quantity<0))
            throw new OrderException('Ledger varian tidak konsisten; rekonsiliasi diperlukan.',409);
    }
    private function assertTransaction(Product $p,User $u): void
    {
        if(DB::transactionLevel()<1||(int)$p->store_id!==(int)$u->store_id)
            throw new \LogicException('Variant stock requires scoped transaction and locked product.');
    }
}
