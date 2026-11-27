<?php
namespace App\Services;

use App\Models\{Product,User,Warehouse,StockLedger};
use Illuminate\Support\Facades\DB;

/** Read-only reconciliation of actual location evidence; older unallocated history remains visible. */
final class WarehouseReconciliation
{
    public function report(User $u,int $id): array
    {
        if(!$u->is_active||!$u->store?->is_active||!$u->checkPermissionTo('view_inventory','web'))throw new OrderException('Akses rekonsiliasi ditolak.',403);
        return DB::transaction(function()use($u,$id){
            $p=Product::withTrashed()->where('store_id',$u->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();
            $ledger=StockLedger::where('product_id',$id)->orderBy('id')->limit(10001)->get();
            if($ledger->count()>10000||$ledger->contains(fn($l)=>(int)$l->store_id!==(int)$u->store_id))throw new OrderException('Batas atau scope ledger tidak valid.',409);
            if(!$p->warehouse_tracking)return ['product_id'=>$id,'tracking'=>false,'verified'=>false,'unlocated_ledger_count'=>$ledger->count(),'read_only'=>true];
            $profile=DB::table('warehouse_stock_profiles')->where('product_id',$id)->where('store_id',$u->store_id)->first();
            if(!$profile)throw new OrderException('Profil lokasi tidak ditemukan.',409);
            $opening=DB::table('warehouse_opening_evidence')->where('product_id',$id)->where('store_id',$u->store_id)->first();
            $anchor=(int)($opening->last_ledger_id??0);
            if($anchor&&!$ledger->contains(fn($l)=>(int)$l->id===$anchor))throw new OrderException('Anchor pembukaan tidak ditemukan.',409);
            $expected=[0=>(int)$p->stock_quantity];
            if(VariantStock::isVariant($p)){
                $v=$p->variants()->orderBy('id')->limit(501)->get();
                if($v->count()>500||(int)$v->sum('stock_quantity')!==(int)$p->stock_quantity)throw new OrderException('Saldo varian tidak valid.',409);
                $expected=$v->mapWithKeys(fn($x)=>[(int)$x->id=>(int)$x->stock_quantity])->all();
            }
            $moves=DB::table('warehouse_stock_movements')->where('product_id',$id)->orderBy('id')->limit(10001)->get();
            $balances=DB::table('warehouse_stock_balances')->where('product_id',$id)->limit(5001)->get();
            if($moves->count()>10000||$balances->count()>5000||$moves->contains(fn($m)=>(int)$m->store_id!==(int)$u->store_id)||$balances->contains(fn($b)=>(int)$b->store_id!==(int)$u->store_id))
                throw new OrderException('Batas atau scope lokasi tidak valid.',409);
            $locations=Warehouse::where('store_id',$u->store_id)->pluck('id')->map(fn($x)=>(int)$x)->flip();
            if(!$locations->has((int)$profile->default_warehouse_id))throw new OrderException('Lokasi default tidak valid.',409);
            $rows=[];$openingMoves=[];
            foreach($moves as $m){
                $r=(array)$m;
                foreach(['id','variant_key','quantity','stock_ledger_id','source_id','destination_id','source_before','source_after','source_revision','destination_before','destination_after','destination_revision'] as $k)$r[$k]=$r[$k]===null?null:(int)$r[$k];
                foreach(['source_id','destination_id'] as $k)if($r[$k]!==null&&!$locations->has($r[$k]))throw new OrderException('Scope gudang mutasi tidak valid.',409);
                if($r['kind']==='opening')$openingMoves[$r['id']]=['warehouse_id'=>$r['destination_id'],'quantity'=>$r['quantity'],'variant_id'=>$r['variant_key']];
                $rows[]=$r;
            }
            if($opening){
                $e=json_decode($opening->allocation,true,512,JSON_THROW_ON_ERROR);$sum=0;
                foreach($e as $l){
                    $key=(int)$l['movement_id'];$expectedMove=['warehouse_id'=>(int)$l['warehouse_id'],'quantity'=>(int)$l['quantity'],'variant_id'=>(int)($l['variant_id']??0)];
                    if(($openingMoves[$key]??null)!==$expectedMove)throw new OrderException('Bukti alokasi pembukaan tidak cocok.',409);
                    $sum+=(int)$l['quantity'];unset($openingMoves[$key]);
                }
                if($openingMoves||$sum!==(int)$opening->stock)throw new OrderException('Jumlah pembukaan tidak cocok.',409);
            }elseif($openingMoves)throw new OrderException('Bukti pembukaan hilang.',409);
            $source=$ledger->mapWithKeys(fn($l)=>[(int)$l->id=>['variant_key'=>(int)$l->variant_id,'quantity'=>(int)$l->quantity]])->all();
            $actual=$balances->map(fn($b)=>['variant_key'=>(int)$b->variant_key,'warehouse_id'=>(int)$b->warehouse_id,'quantity'=>(int)$b->quantity,'revision'=>(int)$b->revision])->all();
            try{$r=WarehouseReconcilePolicy::replay($rows,$source,$actual,$expected,$anchor);}
            catch(\InvalidArgumentException){throw new OrderException('Rantai lokasi tidak cocok dengan ledger/saldo; rekonsiliasi manual diperlukan.',409);}
            $historical=app(WarehouseHistoricalSales::class)->verified($p);
            return $r+['historical_sale_mapping_attested'=>$historical!==null,'product_id'=>$id,'tracking'=>true,'verified'=>true,'unlocated_ledger_count'=>$r['preopening_ledger_count'],'read_only'=>true,'source_document_verified'=>false];
        },3);
    }
}
