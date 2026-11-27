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
        return $out+['entity_opening_present'=>EntityLedger::opened($store),'whole_entity_certified'=>false,
            'limitations'=>['Receipt with invoice may still have uninvoiced quantities','Product profile does not prove every variant enrolled','Unposted expenses and other external historical balances not covered']];
    }
}
