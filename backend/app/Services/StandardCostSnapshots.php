<?php
namespace App\Services;

use App\Models\{Order,StockLedger};
use Illuminate\Support\Facades\DB;

/** Forward-only standard-cost references. No backfill, FIFO claim, or COGS posting. */
final class StandardCostSnapshots
{
    public function sale(Order $o): void
    {
        if(!config('mobile_checkout.standard_cost_enabled'))return;
        $this->scope($o);
        if($o->store->currency!=='IDR')throw new OrderException('Standar biaya pilot hanya untuk IDR.',409);
        $moves=$this->moves($o,'sale');
        foreach($moves as $m){
            $basis=DB::table('finance_authorizations')->where('store_id',$o->store_id)->where('kind','standard_cost')
                ->where('subject_id',$m->product_id)->where('variant_key',(int)$m->variant_id)->where('state','approved')
                ->orderByDesc('decided_at')->orderByDesc('id')->first();
            if(!$basis)throw new OrderException('Standar biaya yang disetujui belum tersedia untuk produk #'.$m->product_id,409);
            $qty=-(int)$m->quantity;$unit=(int)$basis->amount_minor;
            try{$amount=AccountingPolicy::extendedCost($unit,$qty);}
            catch(\InvalidArgumentException){throw new OrderException('Nilai standar biaya tidak valid.',409);}
            DB::table('standard_cost_snapshots')->insert(['store_id'=>$o->store_id,'order_id'=>$o->id,'sale_ledger_id'=>$m->id,
                'stock_ledger_id'=>$m->id,'authorization_id'=>$basis->id,'product_id'=>$m->product_id,'variant_key'=>(int)$m->variant_id,
                'kind'=>'sale','quantity'=>$qty,'unit_minor'=>$unit,'value_minor'=>$amount,'created_at'=>now()]);
        }
    }

    public function reversal(Order $o): void
    {
        $this->scope($o);
        $original=DB::table('standard_cost_snapshots')->where('store_id',$o->store_id)->where('order_id',$o->id)->where('kind','sale')->orderBy('id')->get();
        if($original->isEmpty())return;
        $moves=$this->moves($o,'refund')->groupBy(fn($m)=>$m->product_id.':'.(int)$m->variant_id);
        foreach($original as $r){
            $group=$moves->get($r->product_id.':'.$r->variant_key);
            if(!$group||$group->count()!==1||(int)$group->first()->quantity!==(int)$r->quantity)throw new OrderException('Bukti reversal standar biaya tidak cocok.',409);
            $copy=(array)$r;unset($copy['id']);$copy['kind']='reversal';$copy['stock_ledger_id']=$group->first()->id;$copy['created_at']=now();
            DB::table('standard_cost_snapshots')->insert($copy);
        }
    }
    private function scope(Order $o): void{if(DB::transactionLevel()<1)throw new \LogicException('Cost snapshot requires transaction');}
    private function moves(Order $o,string $type)
    {
        return StockLedger::where('store_id',$o->store_id)->where('reference_type','order')->where('reference_id',$o->id)
            ->where('type',$type)->orderBy('product_id')->orderBy('variant_id')->get();
    }
}
