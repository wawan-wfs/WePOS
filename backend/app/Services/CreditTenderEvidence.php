<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;

final class CreditTenderEvidence
{
    public function rows(array $p): array
    {
        try{return CreditTenderPolicy::decode($p['credit_noncash_tenders']??null);}
        catch(\InvalidArgumentException|\JsonException){throw new OrderException('Bukti tender nonkas tidak valid.',422);}
    }
    public function original(object $a): array
    {
        $auth=DB::table('finance_authorizations')->where('store_id',$a->store_id)->where('id',$a->authorization_id)->where('state','approved')->where('kind','pos_credit_issue')->first();
        if(!$auth)throw new OrderException('Otorisasi tender awal hilang.',409);
        FinanceAuthorizations::assertFingerprint($auth);
        $rows=$this->rows((array)$auth);
        if(CreditTenderPolicy::total($rows)!==(int)$a->noncash_minor)throw new OrderException('Saldo nonkas berbeda.',409);
        $this->verify($auth,$rows);return $rows;
    }
    public function plan(int $store,array $p,?int $except=null): array
    {
        $rows=$this->rows($p);
        if(!$rows)return [];
        if(!in_array($p['kind'],['pos_credit_issue','pos_credit_void'],true)||
            ($p['kind']==='pos_credit_issue'&&!config('mobile_checkout.pos_credit_noncash_enabled')))
            throw new OrderException('Pilot nonkas tidak aktif atau jenis tidak valid.',409);
        // Reserve references across approved and pending requests; store lock held by caller.
        $auths=DB::table('finance_authorizations')->where('store_id',$store)->whereIn('state',['pending','approved'])
            ->whereNotNull('credit_noncash_tenders')->when($except!==null,fn($q)=>$q->where('id','!=',$except))->limit(2001)->get();
        if($auths->count()>2000)throw new OrderException('Batas histori tender.',409);
        foreach($auths as $auth){
            FinanceAuthorizations::assertFingerprint($auth);
            foreach($this->rows((array)$auth) as $prior)foreach($rows as $r)
                if($prior['method']===$r['method']&&strcasecmp($prior['reference'],$r['reference'])===0)
                    throw new OrderException('Referensi tender sudah digunakan.',409);
        }
        return $rows;
    }
    public function append(object $auth,array $rows): void
    {
        foreach($rows as $r)DB::table('pos_credit_tender_references')->insert($r+['store_id'=>$auth->store_id,'authorization_id'=>$auth->id]);
    }
    public function verify(object $auth,array $rows): void
    {
        $actual=DB::table('pos_credit_tender_references')->where('authorization_id',$auth->id)->orderBy('method')->limit(4)->get();
        if($actual->count()!==count($rows))throw new OrderException('Bukti referensi tender hilang.',409);
        foreach($actual as $i=>$r){
            if((int)$r->store_id!==(int)$auth->store_id||['method'=>$r->method,'amount_minor'=>(int)$r->amount_minor,'reference'=>$r->reference,'document_sha256'=>$r->document_sha256]!==$rows[$i])
                throw new OrderException('Bukti referensi tender berbeda.',409);
        }
    }
}
