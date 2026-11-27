<?php
namespace App\Services;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Document matching only; no funds transfer or automatic bank confirmation. */
final class ProviderPayoutEvidence
{
    private const T='provider_payout_entries';
    private function source(int $store,int $id,bool $active): array
    {
        $p=DB::table('provider_status_evidence')->where('store_id',$store)->where('id',$id)->where('environment','production')->where('provider','midtrans')->where('transaction_status','settlement')->first();
        if(!$p||!preg_match('/\A[a-f0-9]{64}\z/',$p->response_digest))throw new OrderException('Bukti status produksi diperlukan.',409);
        $c=DB::table('pos_credit_entries')->where('store_id',$store)->where('id',$p->collection_entry_id)->where('kind','collection')->first();
        $a=$c?DB::table('finance_authorizations')->where('store_id',$store)->where('id',$c->authorization_id)->first():null;
        if(!$c||!$a||$a->credit_shift_id!==null||($a->provider_order_ref??$a->document_ref)!==$p->provider_order_id||(int)$p->amount_minor!==(int)$c->amount_minor||
            ($active&&DB::table('pos_credit_entries')->where('reverses_id',$c->id)->exists()))throw new OrderException('Collection provider tidak cocok.',409);
        app(PosCreditSales::class)->verifiedLines($c);
        $opening=DB::table('entity_gl_entries')->where('store_id',$store)->where('kind','entity_opening')->first();
        if(!$opening||$c->created_at<=$opening->created_at)throw new OrderException('Collection harus sesudah pembukaan entitas.',409);
        return [$p,$c];
    }
    public function plan(User $u,array $a,?int $except=null): array
    {
        $store=(int)$u->store_id;$reverse=$a['kind']==='provider_payout_rev';$id=(int)$a['subject_id'];
        if(DB::transactionLevel()<1||(int)$a['variant_key']!==0||(!$reverse&&!config('mobile_checkout.provider_payout_enabled')))throw new OrderException('Pilot payout tidak aktif.',409);
        $old=null;
        if($reverse){
            $old=DB::table(self::T)->where('store_id',$store)->where('id',$id)->where('kind','match')->lockForUpdate()->first();
            if(!$old||DB::table(self::T)->where('reverses_id',$id)->exists())throw new OrderException('Matching asli tidak tersedia.',409);
            $id=(int)$old->evidence_id;
        }
        [$p,$c]=$this->source($store,$id,true);
        if(DB::table('finance_authorizations')->where('store_id',$store)->whereIn('kind',['provider_payout','provider_payout_rev','ap_bank_match','ar_bank_match'])
            ->whereIn('state',['pending','approved'])->when($except!==null,fn($q)=>$q->where('id','!=',$except))
            ->where(fn($q)=>$q->where('document_ref',$a['document_ref'])->orWhere('document_sha256',$a['document_sha256'])->orWhere(fn($x)=>$x->where('kind',$a['kind'])->where('subject_id',$a['subject_id'])))->exists())
            throw new OrderException('Dokumen payout sudah digunakan.',409);
        try{
            $gross=(int)$a['amount_minor'];if($gross!==(int)$p->amount_minor)throw new \InvalidArgumentException('Gross');
            $lines=ProviderPayoutPolicy::posting($gross,(int)($a['payout_net_minor']??0),(int)($a['payout_fee_minor']??0),$reverse);
            if($reverse&&$lines!==PosCreditPolicy::reversal($this->verifiedLines($old)))throw new \InvalidArgumentException('Original payout');
            if(!$reverse&&DB::table(self::T)->where('store_id',$store)->where('evidence_id',$id)->exists())throw new \InvalidArgumentException('Already matched');
            return ['evidence_id'=>$id,'collection_entry_id'=>(int)$c->id,'kind'=>$reverse?'reverse':'match','reverses_id'=>$old?->id,'lines'=>$lines];
        }catch(\InvalidArgumentException){throw new OrderException('Gross/net/fee tidak cocok.',409);}
    }
    private function digest(array $r): string
    {
        return hash('sha256',json_encode([(int)$r['store_id'],(int)$r['authorization_id'],(int)$r['actor_id'],(int)$r['evidence_id'],(int)$r['collection_entry_id'],
            $r['kind'],(int)$r['reverses_id'],(int)$r['amount_minor'],$r['lines']],JSON_THROW_ON_ERROR));
    }
    public function post(User $u,object $a): void
    {
        if($a->state!=='approved'||(int)$a->store_id!==(int)$u->store_id)throw new OrderException('Otorisasi payout tidak valid.',409);
        $p=$this->plan($u,(array)$a,(int)$a->id);
        $r=['store_id'=>$u->store_id,'authorization_id'=>$a->id,'actor_id'=>$u->id,'evidence_id'=>$p['evidence_id'],'collection_entry_id'=>$p['collection_entry_id'],
            'kind'=>$p['kind'],'reverses_id'=>$p['reverses_id'],'amount_minor'=>$a->amount_minor,'lines'=>json_encode($p['lines'],JSON_THROW_ON_ERROR),'created_at'=>now()];
        $r['digest']=$this->digest($r);$id=DB::table(self::T)->insertGetId($r);
        if(!ActivityLogger::log('finance','provider_payout_'.$p['kind'],'Dokumen pencairan ditinjau',null,['entry_id'=>$id],$u))throw new OrderException('Audit payout gagal.',503);
    }
    public function verifiedLines(object $r): array
    {
        try{
            $a=DB::table('finance_authorizations')->where('store_id',$r->store_id)->where('id',$r->authorization_id)->where('state','approved')->first();
            $reverse=$r->kind==='reverse';
            if(!$a||!in_array($r->kind,['match','reverse'],true)||$a->kind!==($reverse?'provider_payout_rev':'provider_payout')||
                (int)$a->decided_by!==(int)$r->actor_id||(int)$a->subject_id!==($reverse?(int)$r->reverses_id:(int)$r->evidence_id)||
                (int)$a->amount_minor!==(int)$r->amount_minor||!hash_equals($r->digest,$this->digest((array)$r)))throw new \InvalidArgumentException('Payout evidence');
            FinanceAuthorizations::assertFingerprint($a);[$p,$c]=$this->source((int)$r->store_id,(int)$r->evidence_id,false);
            if((int)$c->id!==(int)$r->collection_entry_id||(int)$p->amount_minor!==(int)$r->amount_minor)throw new \InvalidArgumentException('Collection mismatch');
            $lines=ProviderPayoutPolicy::posting((int)$r->amount_minor,(int)$a->payout_net_minor,(int)$a->payout_fee_minor,$reverse);
            if($reverse){
                $o=DB::table(self::T)->where('store_id',$r->store_id)->where('id',$r->reverses_id)->where('kind','match')->first();
                if(!$o||(int)$o->evidence_id!==(int)$r->evidence_id||$lines!==PosCreditPolicy::reversal($this->verifiedLines($o)))throw new \InvalidArgumentException('Original payout');
            }elseif($r->reverses_id!==null||(DB::table('pos_credit_entries')->where('reverses_id',$c->id)->exists()&&!DB::table(self::T)->where('reverses_id',$r->id)->exists()))throw new \InvalidArgumentException('Reversed collection');
            if($lines!==json_decode($r->lines,true,512,JSON_THROW_ON_ERROR))throw new \InvalidArgumentException('Lines');
            return $lines;
        }catch(\InvalidArgumentException|\JsonException){throw new OrderException('Integritas matching payout gagal.',409);}
    }
    public static function guardCollection(int $store,int $id): void
    {
        $r=DB::table(self::T)->where('store_id',$store)->where('collection_entry_id',$id)->where('kind','match')->first();
        if($r&&!DB::table(self::T)->where('reverses_id',$r->id)->exists())throw new OrderException('Reverse matching payout terlebih dahulu.',409);
    }
}
