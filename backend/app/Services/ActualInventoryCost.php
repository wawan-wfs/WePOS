<?php
namespace App\Services;

use App\Models\{Order,Product,StockLedger};
use Illuminate\Support\Facades\DB;

/** Prospective snapshots of verified historical FIFO/weighted-average valuation, store-wide per stock key. */
final class ActualInventoryCost
{
    public function sale(Order $order): void
    {
        if(!config('mobile_checkout.actual_cost_enabled'))return;
        $method=(string)config('mobile_checkout.actual_cost_method');
        if(DB::transactionLevel()<1||$order->store->currency!=='IDR'||!in_array($method,['fifo','weighted_average'],true))
            throw new OrderException('Kebijakan actual cost belum valid.',409);
        foreach($this->moves($order,'sale') as $m){
            $p=Product::where('store_id',$order->store_id)->whereKey($m->product_id)->lockForUpdate()->firstOrFail();
            $variant=(int)$m->variant_id;
            $prior=DB::table('actual_cost_snapshots')->where('store_id',$order->store_id)->where('product_id',$p->id)->where('variant_key',$variant)->where('kind','sale')->first();
            if($prior&&$prior->method!==$method)throw new OrderException('Metode valuasi tidak boleh berubah tanpa migrasi kebijakan.',409);
            $replay=$this->replay($p,$variant,$method);
            $event=$replay['events'][$m->id]??null;
            if(!$event||$event['kind']!=='sale'||$event['quantity']!==-(int)$m->quantity)throw new OrderException('Bukti COGS penjualan hilang.',409);
            DB::table('actual_cost_snapshots')->insert(['store_id'=>$order->store_id,'order_id'=>$order->id,'product_id'=>$p->id,'variant_key'=>$variant,
                'stock_ledger_id'=>$m->id,'sale_ledger_id'=>$m->id,'kind'=>'sale','method'=>$method,'quantity'=>$event['quantity'],'cost_minor'=>$event['cost_minor'],
                'history_digest'=>$replay['digest'],'allocations'=>json_encode($event['allocations'],JSON_THROW_ON_ERROR),'created_at'=>now()]);
        }
    }

    public function reversal(Order $order): void
    {
        if(DB::transactionLevel()<1)throw new \LogicException('Cost reversal requires transaction');
        $rows=DB::table('actual_cost_snapshots')->where('store_id',$order->store_id)->where('order_id',$order->id)->where('kind','sale')->orderBy('id')->get();
        if($rows->isEmpty())return;
        $moves=$this->moves($order,'refund')->groupBy(fn($m)=>$m->product_id.':'.(int)$m->variant_id);
        foreach($rows as $r){
            $group=$moves->get($r->product_id.':'.$r->variant_key);
            if(!$group||$group->count()!==1||(int)$group->first()->quantity!==(int)$r->quantity)throw new OrderException('Bukti reversal actual cost tidak cocok.',409);
            $copy=(array)$r;unset($copy['id']);$copy['kind']='reversal';$copy['stock_ledger_id']=$group->first()->id;$copy['created_at']=now();
            DB::table('actual_cost_snapshots')->insert($copy);
        }
    }

    public function replay(Product $p,int $variant,string $method): array
    {
        // Caller holds product lock; no inferred opening or mutable current cost.
        if(DB::transactionLevel()<1||!$p->track_stock||($variant>0)!==VariantStock::isVariant($p))throw new OrderException('Scope actual cost tidak valid.',409);
        $stock=$variant?$p->variants()->whereKey($variant)->lockForUpdate()->firstOrFail()->stock_quantity:$p->stock_quantity;
        $rows=StockLedger::where('store_id',$p->store_id)->where('product_id',$p->id)
            ->when($variant,fn($q)=>$q->where('variant_id',$variant),fn($q)=>$q->whereNull('variant_id'))
            ->orderBy('id')->limit(10001)->get();
        if($rows->count()>10000)throw new OrderException('Histori actual cost melebihi batas pilot.',409);
        $input=[];$batches=[];$saleByOrder=[];$orders=[];$returns=[];
        foreach($rows as $m){
            $ref=(int)$m->reference_id;
            $r=['id'=>(int)$m->id,'before'=>(int)($variant?$m->variant_quantity_before:$m->quantity_before),
                'delta'=>(int)$m->quantity,'after'=>(int)($variant?$m->variant_quantity_after:$m->quantity_after)];
            if($variant&&($m->variant_quantity_before===null||$m->variant_quantity_after===null))throw new OrderException('Histori saldo varian tidak lengkap.',409);
            if($m->type==='in'&&$m->reference_type==='purchase_receipt_batch'){
                $batches[$ref]??=app(ReceiptEvidence::class)->batch((int)$p->store_id,$ref);
                $line=$batches[$ref]['lines'][$m->id]??null;
                if(!$line)throw new OrderException('Penerimaan tidak terbukti.',409);
                $r+=['kind'=>'receipt','unit_minor'=>$line['unit_minor']];
            }elseif($m->reference_type==='order'&&in_array($m->type,['sale','refund'],true)){
                $orders[$ref]??=Order::withTrashed()->where('store_id',$p->store_id)->whereKey($ref)->first();
                $o=$orders[$ref];
                if(!$o||(!in_array($o->payment_status,['paid','refunded'],true)&&!($o->credit_state!==null&&DB::table('pos_credit_accounts')->where('store_id',$o->store_id)->where('order_id',$o->id)->exists()))||
                    (int)$o->items()->where('product_id',$p->id)->when($variant,fn($q)=>$q->where('variant_id',$variant))->sum('quantity')!==abs((int)$m->quantity))
                    throw new OrderException('Bukti order actual cost tidak cocok.',409);
                if($m->type==='sale'){
                    if(isset($saleByOrder[$ref]))throw new OrderException('Mutasi penjualan ganda.',409);
                    $saleByOrder[$ref]=(int)$m->id;$r+=['kind'=>'sale'];
                }else{
                    if(!isset($saleByOrder[$ref])||!(($o->payment_status==='refunded'&&DB::table('refunds')->where('order_id',$ref)->where('status','approved')->exists())||($o->credit_state==='void'&&DB::table('pos_credit_accounts as a')->join('pos_credit_entries as e','e.account_id','=','a.id')->where('a.store_id',$o->store_id)->where('a.order_id',$ref)->where('e.kind','void')->exists())))
                        throw new OrderException('Bukti refund historis tidak cocok.',409);
                    $r+=['kind'=>'refund','source_id'=>$saleByOrder[$ref]];
                }
            }elseif($m->type==='out'&&$m->reference_type==='supplier_return_batch'){
                $returns[$ref]??=DB::table('supplier_return_batches')->where('store_id',$p->store_id)->where('id',$ref)->where('state','approved')->first();
                $ret=$returns[$ref];$e=$ret?json_decode($ret->evidence,true,512,JSON_THROW_ON_ERROR):[];
                $found=array_values(array_filter($e['lines']??[],fn($l)=>(int)$l['return_ledger_id']===(int)$m->id));
                if(count($found)!==1||(int)$found[0]['product_id']!==(int)$p->id||(int)$found[0]['variant_id']!==$variant||
                    (int)$found[0]['quantity']!==-(int)$m->quantity)throw new OrderException('Bukti retur supplier tidak cocok.',409);
                $batches[$ret->receipt_batch_id]??=app(ReceiptEvidence::class)->batch((int)$p->store_id,(int)$ret->receipt_batch_id);
                $source=$batches[$ret->receipt_batch_id]['lines'][(int)$found[0]['receipt_ledger_id']]??null;
                if(!$source||$source['product_id']!==(int)$p->id||$source['variant_key']!==$variant)
                    throw new OrderException('Bukti asal retur supplier tidak cocok.',409);
                $r+=['kind'=>'supplier_return','source_id'=>$source['ledger_id']];
            }else{throw new OrderException('Histori stok tidak memiliki biaya akuisisi terverifikasi.',409);}
            $input[]=$r;
        }
        try{$result=InventoryCostReplay::replay($method,$input);}
        catch(\InvalidArgumentException){throw new OrderException('Rantai actual cost tidak dapat direkonsiliasi.',409);}
        if($result['stock']!==(int)$stock)throw new OrderException('Saldo aktual berbeda dari replay biaya.',409);
        return $result+['source_rows'=>$input];
    }
    private function moves(Order $o,string $type)
    {
        return StockLedger::where('store_id',$o->store_id)->where('reference_type','order')->where('reference_id',$o->id)
            ->where('type',$type)->orderBy('product_id')->orderBy('variant_id')->get();
    }
}
