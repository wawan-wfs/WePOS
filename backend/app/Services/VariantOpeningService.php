<?php
namespace App\Services;

use App\Models\{OrderItem,Product,PurchaseOrderItem,StockLedger,User};
use Illuminate\Support\Facades\DB;

final class VariantOpeningService
{
    // Intentionally exclude all historical sales/POs: their refund and receipt semantics
    // are product-level. Explicit allocations of stock with only reconciled adjustment history.
    public function migrate(Product $p,User $u,array $input): array
    {
        if(DB::transactionLevel()<1||(int)$p->store_id!==(int)$u->store_id)throw new \LogicException('Scoped locked transaction required');
        if($p->warehouse_tracking||!VariantStock::enabled()||!config('mobile_checkout.variant_opening_enabled')||VariantStock::isVariant($p)||
            !$p->track_stock||!$p->is_active||(int)$p->stock_quantity!==(int)$input['expected_stock']||
            OrderItem::where('product_id',$p->id)->exists()||PurchaseOrderItem::where('product_id',$p->id)->exists())
            throw new OrderException('Produk tidak memenuhi syarat migrasi stok.',409);
        $variants=$p->variants()->orderBy('id')->limit(501)->lockForUpdate()->get();
        if($variants->count()>500||$variants->contains(fn($v)=>$v->stock_quantity!=0||$v->stock_revision!=0))
            throw new OrderException('Saldo atau revisi varian lama tidak nol.',409);
        $rows=StockLedger::where('store_id',$u->store_id)->where('product_id',$p->id)->orderBy('id')->limit(10001)->lockForUpdate()->get();
        if($rows->count()>10000||$rows->isEmpty()||(int)$rows->last()->id!==(int)$input['expected_ledger_id']||
            StockLedger::where('product_id',$p->id)->where('store_id','!=',$u->store_id)->exists())
            throw new OrderException('Ledger sumber berubah atau tidak valid.',409);
        try{
            $allocation=VariantOpeningPlan::validate((int)$p->stock_quantity,$variants->where('is_active',true)->pluck('id')->map(fn($x)=>(int)$x)->all(),$input['allocations']);
            $hash=VariantOpeningPlan::ledgerHash($rows->map(fn($m)=>$m->getAttributes())->all(),(int)$p->stock_quantity);
        }catch(\InvalidArgumentException $e){throw new OrderException('Alokasi atau ledger sumber tidak seimbang.',409);}
        if(!hash_equals($hash,$input['expected_source_hash']))throw new OrderException('Bukti ledger berubah.',409);
        $id=DB::table('variant_opening_allocations')->insertGetId(['store_id'=>$u->store_id,'product_id'=>$p->id,'user_id'=>$u->id,
            'source_ledger_id'=>$rows->last()->id,'aggregate'=>$p->stock_quantity,'allocation'=>json_encode($allocation,JSON_THROW_ON_ERROR),
            'source_hash'=>$hash,'created_at'=>now()]);
        foreach($variants as $v){
            if(isset($allocation[$v->id]))$v->forceFill(['stock_quantity'=>$allocation[$v->id],'stock_revision'=>1])->save();
        }
        $p->forceFill(['stock_mode'=>'variant','has_variants'=>true])->save();
        if(!ActivityLogger::log('stock','variant_opening','Alokasi awal stok varian',$p,['allocation_id'=>$id],$u))
            throw new OrderException('Audit gagal.',503);
        return ['allocation_id'=>$id,'product_id'=>$p->id,'aggregate'=>(int)$p->stock_quantity,'source_hash'=>$hash];
    }
}
