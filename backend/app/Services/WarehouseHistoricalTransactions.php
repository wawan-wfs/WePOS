<?php
namespace App\Services;

use App\Models\{Order,OrderItem,Product,PurchaseOrder,PurchaseOrderItem,StockLedger,User,Warehouse};
use Illuminate\Support\Facades\DB;

/** Restricted V2 migration: complete zero-origin product/variant and receipt batch history. */
final class WarehouseHistoricalTransactions
{
    private function source(Product $p,?int $anchor): array
    {
        $rows=StockLedger::where('store_id',$p->store_id)->where('product_id',$p->id)->when($anchor!==null,fn($q)=>$q->where('id','<=',$anchor))->orderBy('id')->limit(501)->get();
        if($rows->count()>500||$rows->isEmpty())throw new OrderException('Batas histori lokasi.',409);
        $out=[];$receipts=[];
        foreach($rows as $r){
            $kind=$r->type;$ref=null;$original=null;$known=null;$v=(int)$r->variant_id;$qty=abs((int)$r->quantity);
            if(in_array($kind,['sale','refund'],true)){
                $o=Order::withTrashed()->where('store_id',$p->store_id)->whereKey($r->reference_id)->first();
                if($r->reference_type!=='order'||!$o||$o->trashed()||$o->credit_state!==null||!in_array($o->payment_status,['paid','refunded'],true)||
                    (int)$o->items()->where('product_id',$p->id)->when($v,fn($q)=>$q->where('variant_id',$v),fn($q)=>$q)->sum('quantity')!==$qty||
                    ($kind==='refund'&&($o->payment_status!=='refunded'||!$o->refunds()->where('status','approved')->exists())))throw new OrderException('Bukti order historis tidak cocok.',409);
                $ref=(int)$o->id;$known=$o->warehouse_id===null?null:(int)$o->warehouse_id;
            }elseif($kind==='in'&&$r->reference_type==='purchase_receipt_batch'){
                $ref=(int)$r->reference_id;$receipt=$receipts[$ref]??=app(ReceiptEvidence::class)->batch((int)$p->store_id,$ref);
                $line=$receipt['lines'][(int)$r->id]??null;
                if(!$line||$line['product_id']!==(int)$p->id||$line['variant_key']!==$v||$line['quantity']!==$qty)throw new OrderException('Bukti receipt tidak cocok.',409);
                $batch=DB::table('purchase_receipt_batches')->where('store_id',$p->store_id)->where('id',$ref)->first();
                $raw=json_decode($batch->evidence,true,512,JSON_THROW_ON_ERROR);
                foreach($raw['lines'] as $l)if((int)$l['ledger_id']===(int)$r->id&&isset($l['warehouse_id']))$known=(int)$l['warehouse_id'];
                $kind='receipt';
            }elseif($kind==='out'&&$r->reference_type==='supplier_return_batch'){
                $ref=(int)$r->reference_id;$b=DB::table('supplier_return_batches')->where('store_id',$p->store_id)->where('id',$ref)->where('state','approved')->first();
                if(!$b)throw new OrderException('Bukti retur asli diperlukan.',409);
                $raw=json_decode($b->evidence,true,512,JSON_THROW_ON_ERROR);$matches=array_values(array_filter($raw['lines']??[],fn($l)=>(int)$l['return_ledger_id']===(int)$r->id));
                if(count($matches)!==1||($raw['settlement_recorded']??null)!==false)throw new OrderException('Bukti retur tidak cocok.',409);
                $l=$matches[0];$original=(int)$l['receipt_ledger_id'];
                $receipt=$receipts[(int)$b->receipt_batch_id]??=app(ReceiptEvidence::class)->batch((int)$p->store_id,(int)$b->receipt_batch_id);
                $initial=$receipt['lines'][$original]??null;
                if(!$initial||$initial['product_id']!==(int)$p->id||$initial['variant_key']!==$v||(int)$l['quantity']!==$qty||
                    (int)$l['product_id']!==(int)$p->id||(int)$l['variant_id']!==$v||
                    AccountingPolicy::minor($r->unit_cost)!==$initial['unit_minor'])throw new OrderException('Retur tidak cocok dengan receipt.',409);
                $known=isset($l['warehouse_id'])?(int)$l['warehouse_id']:null;$kind='supplier_return';
            }elseif($r->reference_id!==null||($r->reference_type!==null&&!($kind==='opname'&&$r->reference_type==='variant_opname')))
                throw new OrderException('Referensi histori belum didukung.',409);
            $out[]=['id'=>(int)$r->id,'variant'=>$v,'before'=>(int)$r->quantity_before,'after'=>(int)$r->quantity_after,'delta'=>(int)$r->quantity,
                'kind'=>$kind,'reference_id'=>$ref,'original_ledger_id'=>$original,'known_warehouse_id'=>$known,
                'variant_before'=>$r->variant_quantity_before===null?null:(int)$r->variant_quantity_before,'variant_after'=>$r->variant_quantity_after===null?null:(int)$r->variant_quantity_after,'revision'=>$r->variant_stock_revision===null?null:(int)$r->variant_stock_revision];
        }
        return $out;
    }
    public function replay(Product $p,array $a,int $stock,?int $anchor=null): array
    {
        try{
            $map=json_decode($a['warehouse_mapping'],true,512,JSON_THROW_ON_ERROR);$physical=json_decode($a['warehouse_physical'],true,512,JSON_THROW_ON_ERROR);
            $locations=array_unique(array_merge([(int)$a['warehouse_default_id']],array_column($map,'warehouse_id'),array_column($physical,'warehouse_id')));
            if(count($locations)>100||Warehouse::where('store_id',$p->store_id)->whereIn('id',$locations)->count()!==count($locations))throw new \InvalidArgumentException('Location scope');
            $variant=VariantStock::isVariant($p);
            $r=WarehouseHistoricalTransactionPolicy::replay($this->source($p,$anchor),$map,$physical,$stock,$variant);
            if($anchor===null&&$variant){
                $vs=$p->variants()->orderBy('id')->limit(51)->lockForUpdate()->get();
                if($vs->count()>50)throw new \InvalidArgumentException('Variant limit');
                foreach($vs as $v){
                    $state=$r['variants'][(int)$v->id]??['quantity'=>0,'revision'=>0];
                    if($state!==['quantity'=>(int)$v->stock_quantity,'revision'=>(int)$v->stock_revision]||(!$v->is_active&&$state['quantity']!==0))throw new \InvalidArgumentException('Variant projection');
                    unset($r['variants'][(int)$v->id]);
                    $r['expected'][(int)$v->id]=$state['quantity'];
                }
                if($r['variants'])throw new \InvalidArgumentException('Unknown variant history');
            }
            return $r+['variant_mode'=>$variant];
        }catch(\InvalidArgumentException|\JsonException|\TypeError){throw new OrderException('Bukti histori lokasi v2 tidak cocok.',409);}
    }
    public function plan(User $u,array $a,?int $except=null): array
    {
        if(DB::transactionLevel()<1||!config('mobile_checkout.warehouse_historical_transactions_enabled')||!WarehouseStock::enabled()||!config('mobile_checkout.warehouse_opening_enabled')||
            !$u->checkPermissionTo('manage_inventory','web')||(int)$a['amount_minor']!==0||(int)$a['variant_key']!==0)throw new OrderException('Pilot lokasi v2 nonaktif.',409);
        $p=Product::where('store_id',$u->store_id)->whereKey($a['subject_id'])->lockForUpdate()->firstOrFail();
        if($p->warehouse_tracking||!$p->is_active||!$p->track_stock||!in_array($p->stock_mode,['product','variant'],true)||
            (VariantStock::isVariant($p)&&!VariantStock::enabled())||(!VariantStock::isVariant($p)&&$p->variants()->where('stock_quantity','!=',0)->exists())||
            OrderItem::where('product_id',$p->id)->whereHas('order',fn($q)=>$q->whereIn('status',['pending','processing','ready']))->exists()||
            PurchaseOrder::where('store_id',$u->store_id)->whereIn('status',['pending','ordered','partial'])->whereHas('items',fn($q)=>$q->where('product_id',$p->id))->exists()||
            DB::table('supplier_return_batches')->where('store_id',$u->store_id)->where('state','pending')->exists()||
            DB::table('warehouse_stock_profiles')->where('product_id',$p->id)->exists()||DB::table('warehouse_stock_movements')->where('product_id',$p->id)->exists()||DB::table('warehouse_stock_balances')->where('product_id',$p->id)->exists())
            throw new OrderException('Histori aktif atau lokasi sudah terdaftar.',409);
        if(DB::table('finance_authorizations')->where('store_id',$u->store_id)->whereIn('kind',['warehouse_history_open','warehouse_history_v2'])->where('subject_id',$p->id)
            ->whereIn('state',['pending','approved'])->when($except!==null,fn($q)=>$q->where('id','!=',$except))->exists())throw new OrderException('Pembukaan sudah diajukan.',409);
        $r=$this->replay($p,$a,(int)$p->stock_quantity);
        if(!hash_equals($r['digest'],$a['source_digest']??''))throw new OrderException('Digest berubah.',409);
        return $r+['product'=>$p,'stock'=>(int)$p->stock_quantity];
    }
    public function preview(User $u,int $id,array $input): array
    {
        if(!FinanceAuthorizations::canDraft($u)||!$u->checkPermissionTo('manage_inventory','web'))throw new OrderException('Akses lokasi ditolak.',403);
        return DB::transaction(function()use($u,$id,$input){
            $p=Product::where('store_id',$u->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();$r=$this->replay($p,$input,(int)$p->stock_quantity);
            return ['source_digest'=>$r['digest'],'stock'=>(int)$p->stock_quantity,'last_ledger_id'=>$r['last_ledger_id'],'read_only'=>true];
        },3);
    }
    public function post(User $u,object $a): void
    {
        if($a->state!=='approved'||(int)$a->store_id!==(int)$u->store_id)throw new OrderException('Approval histori invalid.',409);
        $r=$this->plan($u,(array)$a,(int)$a->id);
        $o=app(WarehouseStock::class)->historicalSalesOpening($r['product'],$u,$r,$a);
        DB::table('warehouse_historical_sale_evidence')->insert(['store_id'=>$u->store_id,'product_id'=>$r['product']->id,'authorization_id'=>$a->id,'opening_id'=>$o['opening_id'],'last_ledger_id'=>$r['last_ledger_id'],'digest'=>$r['digest'],'created_at'=>now()]);
    }
    public function receiptLocation(Product $p,int $ledger,int $variant,int $quantity): int
    {
        $r=app(WarehouseHistoricalSales::class)->verified($p);$l=$r['receipts'][$ledger]??null;
        if(!$l||$l['variant']!==$variant||$l['quantity']!==$quantity)throw new OrderException('Lokasi receipt historis belum terbukti.',409);
        return $l['warehouse_id'];
    }
}
