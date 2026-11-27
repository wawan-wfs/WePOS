<?php
namespace App\Services;

use App\Models\{Order,OrderItem,Product,PurchaseOrderItem,StockLedger,User,Warehouse};
use Illuminate\Support\Facades\DB;

/** Restricted product-level sale history. External location documents are operator-attested, not provider verified. */
final class WarehouseHistoricalSales
{
    private function source(Product $p,?int $anchor=null): array
    {
        $rows=StockLedger::where('store_id',$p->store_id)->where('product_id',$p->id)
            ->when($anchor!==null,fn($q)=>$q->where('id','<=',$anchor))->orderBy('id')->limit(501)->get();
        if($rows->count()>500||$rows->isEmpty())throw new OrderException('Batas histori lokasi.',409);
        $out=[];
        foreach($rows as $r){
            if($r->variant_id!==null)throw new OrderException('Histori varian memerlukan migrasi tersendiri.',409);
            $order=null;
            if(in_array($r->type,['sale','refund'],true)){
                $o=Order::withTrashed()->where('store_id',$p->store_id)->whereKey($r->reference_id)->first();
                if($r->reference_type!=='order'||!$o||$o->trashed()||$o->warehouse_id!==null||
                    !in_array($o->payment_status,['paid','refunded'],true)||$o->credit_state!==null||
                    (int)$o->items()->where('product_id',$p->id)->sum('quantity')!==abs((int)$r->quantity)||
                    ($r->type==='refund'&&(!$o->refunds()->where('status','approved')->exists()||$o->payment_status!=='refunded')))
                    throw new OrderException('Bukti penjualan/refund historis tidak cocok.',409);
                $order=(int)$o->id;
            }elseif($r->reference_type!==null||$r->reference_id!==null)throw new OrderException('Referensi histori belum didukung.',409);
            $out[]=['id'=>(int)$r->id,'before'=>(int)$r->quantity_before,'after'=>(int)$r->quantity_after,'delta'=>(int)$r->quantity,
                'type'=>$r->type,'order_id'=>$order];
        }
        return $out;
    }
    private function replay(Product $p,array $a,int $stock,?int $anchor=null): array
    {
        try{
            $map=json_decode($a['warehouse_mapping'],true,512,JSON_THROW_ON_ERROR);$physical=json_decode($a['warehouse_physical'],true,512,JSON_THROW_ON_ERROR);
            $locations=array_unique(array_merge([(int)$a['warehouse_default_id']],array_column($map,'warehouse_id'),array_column($physical,'warehouse_id')));
            if(count($locations)>100||Warehouse::where('store_id',$p->store_id)->whereIn('id',$locations)->count()!==count($locations))throw new \InvalidArgumentException('Location scope');
            return WarehouseHistoricalSalePolicy::replay($this->source($p,$anchor),$map,$physical,$stock);
        }catch(\InvalidArgumentException|\JsonException|\TypeError){throw new OrderException('Rantai histori atau dokumen lokasi tidak cocok.',409);}
    }
    public function plan(User $u,array $a,?int $except=null): array
    {
        if(DB::transactionLevel()<1||!config('mobile_checkout.warehouse_historical_sales_enabled')||!WarehouseStock::enabled()||
            !config('mobile_checkout.warehouse_opening_enabled')||!$u->checkPermissionTo('manage_inventory','web')||
            (int)$a['amount_minor']!==0||(int)$a['variant_key']!==0)throw new OrderException('Pilot histori lokasi tidak aktif atau scope ditolak.',409);
        $p=Product::where('store_id',$u->store_id)->whereKey($a['subject_id'])->lockForUpdate()->firstOrFail();
        if($p->warehouse_tracking||!$p->is_active||!$p->track_stock||$p->stock_mode!=='product'||
            $p->variants()->where('stock_quantity','!=',0)->exists()||PurchaseOrderItem::where('product_id',$p->id)->exists()||
            OrderItem::where('product_id',$p->id)->whereHas('order',fn($q)=>$q->where('store_id',$u->store_id)->whereIn('status',['pending','processing','ready']))->exists()||
            DB::table('warehouse_stock_profiles')->where('product_id',$p->id)->exists()||
            DB::table('warehouse_stock_movements')->where('product_id',$p->id)->exists()||
            DB::table('warehouse_stock_balances')->where('product_id',$p->id)->exists())throw new OrderException('Produk tidak memenuhi scope histori penjualan.',409);
        if(DB::table('finance_authorizations')->where('store_id',$u->store_id)->whereIn('kind',['warehouse_history_open','warehouse_history_v2'])->where('subject_id',$p->id)
            ->whereIn('state',['pending','approved'])->when($except!==null,fn($q)=>$q->where('id','!=',$except))->exists())throw new OrderException('Dokumen pembukaan sudah ada.',409);
        $r=$this->replay($p,$a,(int)$p->stock_quantity);
        if(!hash_equals($r['digest'],$a['source_digest']??''))throw new OrderException('Digest histori/physical count berubah.',409);
        return $r+['product'=>$p,'stock'=>(int)$p->stock_quantity];
    }
    public function preview(User $u,int $id,array $input): array
    {
        if(!FinanceAuthorizations::canDraft($u)||!$u->checkPermissionTo('manage_inventory','web'))throw new OrderException('Akses histori lokasi ditolak.',403);
        return DB::transaction(function()use($u,$id,$input){
            $p=Product::where('store_id',$u->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();
            $r=$this->replay($p,$input,(int)$p->stock_quantity);
            return ['source_digest'=>$r['digest'],'stock'=>(int)$p->stock_quantity,'last_ledger_id'=>$r['last_ledger_id'],'read_only'=>true];
        },3);
    }
    public function post(User $u,object $a): void
    {
        if($a->state!=='approved'||(int)$a->store_id!==(int)$u->store_id)throw new OrderException('Persetujuan histori tidak valid.',409);
        $r=$this->plan($u,(array)$a,(int)$a->id);
        $opening=app(WarehouseStock::class)->historicalSalesOpening($r['product'],$u,$r,$a);
        DB::table('warehouse_historical_sale_evidence')->insert(['store_id'=>$u->store_id,'product_id'=>$r['product']->id,'authorization_id'=>$a->id,
            'opening_id'=>$opening['opening_id'],'last_ledger_id'=>$r['last_ledger_id'],'digest'=>$r['digest'],'created_at'=>now()]);
    }
    public function verified(Product $p): ?array
    {
        $e=DB::table('warehouse_historical_sale_evidence')->where('store_id',$p->store_id)->where('product_id',$p->id)->first();
        if(!$e)return null;
        $a=DB::table('finance_authorizations')->where('store_id',$p->store_id)->where('id',$e->authorization_id)->whereIn('kind',['warehouse_history_open','warehouse_history_v2'])->where('state','approved')->first();
        $o=DB::table('warehouse_opening_evidence')->where('store_id',$p->store_id)->where('product_id',$p->id)->where('id',$e->opening_id)->first();
        if(!$a||!$o||(int)$a->subject_id!==(int)$p->id||(int)$o->last_ledger_id!==(int)$e->last_ledger_id||
            (int)$o->default_warehouse_id!==(int)$a->warehouse_default_id||$a->source_digest!==$e->digest||$o->history_digest!==$e->digest)
            throw new OrderException('Bukti lokasi historis berubah.',409);
        FinanceAuthorizations::assertFingerprint($a);
        $r=$a->kind==='warehouse_history_v2'?app(WarehouseHistoricalTransactions::class)->replay($p,(array)$a,(int)$o->stock,(int)$e->last_ledger_id):$this->replay($p,(array)$a,(int)$o->stock,(int)$e->last_ledger_id);
        if(!hash_equals($e->digest,$r['digest'])||$r['last_ledger_id']!==(int)$e->last_ledger_id)throw new OrderException('Digest histori lokasi berbeda.',409);
        $expected=$a->kind==='warehouse_history_v2'?$r['allocation']:[0=>$r['allocation']];
        try{$cells=json_decode($o->allocation,true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new OrderException('Alokasi pembukaan rusak.',409);}
        if(!is_array($cells)||!array_is_list($cells)||count($cells)>100)throw new OrderException('Alokasi pembukaan invalid.',409);
        $actual=[];foreach($cells as $cell){$v=(int)($cell['variant_id']??0);$w=(int)($cell['warehouse_id']??0);$q=(int)($cell['quantity']??0);
            if($w<1||$q<1||isset($actual[$v][$w]))throw new OrderException('Alokasi pembukaan invalid.',409);
            $actual[$v][$w]=$q;
        }
        ksort($actual,SORT_NUMERIC);foreach($actual as &$locations)ksort($locations,SORT_NUMERIC);unset($locations);
        if($actual!==$expected)throw new OrderException('Alokasi pembukaan berbeda dari replay sumber.',409);
        return $r;
    }
    public function originalLocation(Product $p,int $order,int $quantity,int $variant=0): int
    {
        $r=$this->verified($p);$sale=$r['sales'][$variant.':'.$order]??($variant===0?($r['sales'][$order]??null):null);
        if(!$sale||$sale[1]!==$quantity)throw new OrderException('Lokasi asli penjualan belum terbukti.',409);
        return $sale[0];
    }
}
