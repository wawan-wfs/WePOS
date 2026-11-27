<?php
namespace App\Services;

use App\Models\{Order,User};
use Illuminate\Support\Facades\DB;

/** Count uncovered sources without fabricating journals or claiming statutory completeness. */
final class LedgerSourceCoverage
{
    public function tender(object $e,array $lines): void
    {
        $order=Order::withTrashed()->where('store_id',$e->store_id)->whereKey($e->order_id)->first();
        if(!$order||$order->trashed()||$order->credit_state!==null||!in_array($order->payment_status,['paid','refunded'],true))
            throw new \InvalidArgumentException('Order source mismatch');
        $payments=$order->payments()->orderBy('id')->limit(101)->get();
        $sale=AccountingPolicy::sale($order->total,$order->tax_amount,$order->service_charge,
            $payments->map(fn($p)=>['method'=>$p->payment_method,'amount'=>$p->amount])->all());
        if($e->kind==='sale'){
            if($e->reverses_id!==null||$lines!==$sale)throw new \InvalidArgumentException('Sale source mismatch');
            $reversed=DB::table('accounting_entries')->where('store_id',$e->store_id)->where('order_id',$order->id)->where('kind','reversal')->where('reverses_id',$e->id)->count();
            if($reversed!==($order->payment_status==='refunded'?1:0))throw new \InvalidArgumentException('Sale reversal coverage');
        }elseif($e->kind==='reversal'){
            $original=DB::table('accounting_entries')->where('store_id',$e->store_id)->where('order_id',$order->id)->where('id',$e->reverses_id)->where('kind','sale')->first();
            $refunds=$order->refunds()->where('status','approved')->limit(2)->get();
            if(!$original||$order->payment_status!=='refunded'||$refunds->count()!==1||
                AccountingPolicy::minor($refunds->first()->amount)!==AccountingPolicy::minor($order->total)||
                $lines!==AccountingPolicy::reverse($sale))throw new \InvalidArgumentException('Refund source mismatch');
        }else throw new \InvalidArgumentException('Unknown tender event');
    }
    public function gaps(User $u): array
    {
        $store=(int)$u->store_id;
        $missingTender=DB::table('orders as o')->where('o.store_id',$store)->whereIn('o.payment_status',['paid','refunded'])
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('accounting_entries as e')->whereColumn('e.store_id','o.store_id')->whereColumn('e.order_id','o.id')->where('e.kind','sale'));
        $missingCredit=DB::table('orders as o')->where('o.store_id',$store)->whereNotNull('o.credit_state')
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('pos_credit_accounts as a')->whereColumn('a.store_id','o.store_id')->whereColumn('a.order_id','o.id'));
        $missingReceipt=DB::table('purchase_receipt_batches as r')->where('r.store_id',$store)
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('supplier_payable_entries as e')->whereColumn('e.store_id','r.store_id')->whereColumn('e.receipt_batch_id','r.id')->where('e.kind','invoice'));
        $missingProduct=DB::table('products as p')->where('p.store_id',$store)->where('p.track_stock',true)
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('inventory_gl_profiles as g')->whereColumn('g.store_id','p.store_id')->whereColumn('g.product_id','p.id'));
        $queries=['unposted_tender_orders'=>[$missingTender,'o.id'],'credit_orders_without_account'=>[$missingCredit,'o.id'],
            'receipt_batches_without_invoice'=>[$missingReceipt,'r.id'],'tracked_products_without_profile'=>[$missingProduct,'p.id']];
        $out=[];
        foreach($queries as $key=>[$q,$column]){
            $count=(clone $q)->count();$out[$key]=['count'=>$count,'sample_ids'=>$q->orderBy($column)->limit(20)->pluck($column)->map(fn($x)=>(int)$x)->all()];
        }
        // Detect actual partial receipt quantities and unregistered variant keys.
        $batches=DB::table('purchase_receipt_batches')->where('store_id',$store)->orderBy('id')->limit(1001)->pluck('id');
        $partial=[];$partialCount=0;
        if($batches->count()<=1000)foreach($batches as $id){
            $receipt=app(ReceiptEvidence::class)->batch($store,(int)$id);
            $auths=DB::table('finance_authorizations')->where('store_id',$store)->where('subject_id',$id)->whereIn('kind',['supplier_invoice','supplier_invoice_partial'])->where('state','approved')->limit(101)->get();
            if($auths->count()>100)throw new OrderException('Batas invoice receipt.',409);
            $reserved=[];$full=false;
            foreach($auths as $a){
                FinanceAuthorizations::assertFingerprint($a);
                $entry=DB::table('supplier_payable_entries')->where('store_id',$store)->where('authorization_id',$a->id)->where('kind','invoice')->first();
                if(!$entry)throw new OrderException('Invoice approved tanpa jurnal.',409);
                if($a->kind==='supplier_invoice'){if($full||$reserved)throw new OrderException('Invoice penuh ganda.',409);$full=true;continue;}
                if($full)throw new OrderException('Invoice penuh dan parsial bercampur.',409);
                $m=PartialInvoicePolicy::match($receipt['lines'],$reserved,json_decode($a->invoice_lines,true,512,JSON_THROW_ON_ERROR),(int)$a->tax_minor,(int)$a->freight_minor,(int)$a->amount_minor);
                foreach($m['lines'] as $l)$reserved[$l['ledger_id']]=($reserved[$l['ledger_id']]??0)+$l['quantity'];
            }
            if(!$full&&array_filter($receipt['lines'],fn($l)=>($reserved[$l['ledger_id']]??0)!==$l['quantity'])){
                $partialCount++;if(count($partial)<20)$partial[]=(int)$id;
            }
        }
        $out['receipts_with_uninvoiced_quantity']=['count'=>$batches->count()>1000?null:$partialCount,'sample_ids'=>$partial,'complete'=>$batches->count()<=1000];
        $variant=DB::table('product_variants as v')->join('products as p','p.id','=','v.product_id')->where('p.store_id',$store)->where('p.track_stock',true)->where('p.stock_mode','variant')
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('inventory_gl_profiles as g')->whereColumn('g.store_id','p.store_id')->whereColumn('g.product_id','p.id')->whereColumn('g.variant_key','v.id'));
        $out['variants_without_profile']=['count'=>(clone $variant)->count(),'sample_ids'=>$variant->orderBy('v.id')->limit(20)->pluck('v.id')->map(fn($id)=>(int)$id)->all()];
        return $out+['entity_opening_present'=>EntityLedger::opened($store),'whole_entity_certified'=>false,
            'limitations'=>['Receipt quantity scan bounded to 1000 batches','Unposted expenses and other external historical balances not covered']];
    }
}
