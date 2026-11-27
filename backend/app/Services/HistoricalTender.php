<?php
namespace App\Services;

use App\Models\{Order,Store,User};
use Illuminate\Support\Facades\DB;

/** Explicitly approved import of existing tender evidence. No synthetic payment or stock writes. */
final class HistoricalTender
{
    private function evidence(User $u,int $id): array
    {
        if(DB::transactionLevel()<1||!FinanceAuthorizations::canDraft($u)||$u->store->currency!=='IDR')throw new OrderException('Akses histori ditolak.',403);
        if(EntityLedger::opened((int)$u->store_id))throw new OrderException('Pembukaan entitas sudah ada; backfill dapat menggandakan saldo.',409);
        $o=Order::where('store_id',$u->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();
        if($o->credit_state!==null||DB::table('accounting_entries')->where('store_id',$u->store_id)->where('order_id',$id)->exists())
            throw new OrderException('Order sudah memiliki jurnal atau merupakan order kredit.',409);
        $payments=$o->payments()->orderBy('id')->limit(101)->lockForUpdate()->get();
        $refunds=$o->refunds()->orderBy('id')->limit(2)->lockForUpdate()->get();
        $actors=$payments->pluck('user_id')->merge($refunds->pluck('approved_by'))->filter()->unique()->values();
        if(User::where('store_id',$u->store_id)->whereIn('id',$actors)->count()!==$actors->count())
            throw new OrderException('Scope bukti operator tidak cocok.',409);
        $p=$payments->map(fn($r)=>['id'=>(int)$r->id,'user_id'=>(int)$r->user_id,'method'=>$r->payment_method,'amount'=>$r->amount,
            'tendered_amount'=>$r->tendered_amount,'reference'=>$r->reference])->all();
        $r=$refunds->map(fn($x)=>['id'=>(int)$x->id,'status'=>$x->status,'amount'=>$x->amount,'approved_by'=>(int)$x->approved_by,
            'approved_at'=>$x->approved_at?->toISOString(),'reason'=>$x->reason])->all();
        try{
            if(collect($p)->contains(fn($x)=>!$x['user_id']))throw new \InvalidArgumentException('Operator missing');
            $plan=HistoricalTenderPolicy::plan($o->total,$o->tax_amount,$o->service_charge,$o->paid_amount,$o->change_amount,$o->status,$o->payment_status,$p,$r);
            $digest=hash('sha256',json_encode([(int)$o->id,(int)$o->store_id,$o->total,$o->tax_amount,$o->service_charge,$o->paid_amount,$o->change_amount,$o->status,$o->payment_status,$p,$r],JSON_THROW_ON_ERROR));
        }catch(\InvalidArgumentException|\TypeError|\JsonException){throw new OrderException('Bukti tender/refund historis tidak lengkap atau tidak cocok.',409);}
        return $plan+['order'=>$o,'source_digest'=>$digest,'amount'=>$o->total];
    }
    public function preview(User $u,int $id): array
    {
        return DB::transaction(function()use($u,$id){
            $u->setRelation('store',Store::whereKey($u->store_id)->lockForUpdate()->firstOrFail());
            $p=$this->evidence($u,$id);unset($p['order']);
            return $p+['order_id'=>$id,'read_only'=>true,'provider_settlement_verified'=>false];
        },3);
    }
    public function plan(User $u,array $p,?int $except=null): array
    {
        if(!config('mobile_checkout.historical_tender_enabled')||(int)$p['variant_key']!==0)throw new OrderException('Pilot histori nonaktif atau scope tidak valid.',409);
        $id=(int)$p['subject_id'];$result=$this->evidence($u,$id);
        if(!is_string($p['source_digest']??null)||!hash_equals($result['source_digest'],$p['source_digest'])||
            AccountingPolicy::minor($result['amount'])!==(int)$p['amount_minor'])throw new OrderException('Digest atau nilai histori berubah.',409);
        if(DB::table('finance_authorizations')->where('store_id',$u->store_id)->where('kind','historical_tender')
            ->whereIn('state',['pending','approved'])->when($except!==null,fn($q)=>$q->where('id','!=',$except))
            ->where(fn($q)=>$q->where('subject_id',$id)->orWhere('document_ref',$p['document_ref']))->exists())
            throw new OrderException('Bukti histori sudah digunakan.',409);
        return $result;
    }
}
