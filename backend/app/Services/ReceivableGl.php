<?php
namespace App\Services;

use App\Models\{Customer,Store,User};
use Illuminate\Support\Facades\DB;

/** Approved external opening balance and collection attestations, separate from POS revenue. */
final class ReceivableGl
{
    private const TABLE='receivable_gl_entries';
    public function validate(User $u,array $p,?int $except=null): void
    {
        if(DB::transactionLevel()<1||!config('mobile_checkout.receivable_gl_enabled')||(int)$p['variant_key']!==0||(int)$p['amount_minor']<1)
            throw new OrderException('Scope piutang tidak valid.',409);
        if($p['kind']==='receivable_opening'){
            $customer=Customer::where('store_id',$u->store_id)->whereKey($p['subject_id'])->lockForUpdate()->firstOrFail();
            if(DB::table('finance_authorizations')->where('store_id',$u->store_id)->where('kind','receivable_opening')->whereIn('state',['pending','approved'])
                ->when($except!==null,fn($q)=>$q->where('id','!=',$except))->where(fn($q)=>$q->where('subject_id',$customer->id)->orWhere('document_ref',$p['document_ref'])->orWhere('document_sha256',$p['document_sha256']))->exists())
                throw new OrderException('Saldo awal atau dokumen piutang sudah digunakan.',409);
        }elseif($p['kind']==='receivable_collection'){
            $opening=$this->opening($u,(int)$p['subject_id']);
            if((int)$p['amount_minor']>$this->balance($u,$opening))throw new OrderException('Penerimaan melebihi piutang tersisa.',409);
            if(DB::table('finance_authorizations')->where('store_id',$u->store_id)->where('kind','receivable_collection')->whereIn('state',['pending','approved'])
                ->when($except!==null,fn($q)=>$q->where('id','!=',$except))
                ->where(fn($q)=>$q->where('document_ref',$p['document_ref'])->orWhere('document_sha256',$p['document_sha256']))->exists())
                throw new OrderException('Bukti penerimaan sudah digunakan.',409);
        }else throw new OrderException('Jenis piutang tidak valid.',422);
    }

    private function opening(User $u,int $id): object
    {
        $r=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('authorization_id',$id)->where('kind','opening')->lockForUpdate()->first();
        if(!$r)throw new OrderException('Saldo awal piutang tidak ditemukan.',409);
        $this->verifiedLines($r);return $r;
    }
    public function balance(User $u,object $opening): int
    {
        $rows=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('opening_authorization_id',$opening->authorization_id)->where('kind','!=','opening')->orderBy('id')->limit(1001)->lockForUpdate()->get();
        $events=[];
        foreach($rows as $r){
            $this->verifiedLines($r);
            if((int)$r->customer_id!==(int)$opening->customer_id)throw new OrderException('Scope histori piutang tidak valid.',409);
            $events[]=['id'=>(int)$r->id,'kind'=>match($r->kind){'collection'=>'payment','collection_reverse'=>'payment_reverse',default=>throw new OrderException('Jenis histori piutang tidak valid.',409)},'amount_minor'=>(int)$r->amount_minor,'reverses_id'=>$r->reverses_id===null?null:(int)$r->reverses_id];
        }
        try{return FinanceControlPolicy::outstanding((int)$opening->amount_minor,$events);}
        catch(\InvalidArgumentException){throw new OrderException('Histori piutang tidak konsisten.',409);}
    }
    public function post(User $u,object $a): void
    {
        if($a->state!=='approved'||(int)$a->store_id!==(int)$u->store_id)throw new OrderException('Otorisasi piutang tidak valid.',409);
        $this->validate($u,(array)$a,(int)$a->id);
        if($a->kind==='receivable_opening'){
            $this->append($u,$a,(int)$a->subject_id,(int)$a->id,'opening',null,'Saldo awal eksternal disetujui');
        }else{
            $opening=$this->opening($u,(int)$a->subject_id);
            $this->append($u,$a,(int)$opening->customer_id,(int)$opening->authorization_id,'collection',null,'Bukti penerimaan eksternal ditinjau');
        }
    }
    public function reverse(User $u,int $id,string $reason): array
    {
        return DB::transaction(function()use($u,$id,$reason){
            $u=PosWriteGuard::operator($u);$s=Store::whereKey($u->store_id)->lockForUpdate()->firstOrFail();$u->setRelation('store',$s);
            if(!FinanceAuthorizations::canDraft($u)||!$u->hasRole('owner')||$s->currency!=='IDR')throw new OrderException('Akses reversal piutang ditolak.',403);
            $reason=trim($reason);if($reason==='')throw new OrderException('Alasan wajib.',422);
            $a=DB::table('finance_authorizations')->where('store_id',$u->store_id)->where('id',$id)->where('kind','receivable_collection')->where('state','approved')->lockForUpdate()->first();
            if(!$a||(int)$a->requested_by===(int)$u->id)throw new OrderException('Otorisasi berbeda diperlukan.',403);
            $r=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('authorization_id',$id)->where('kind','collection')->lockForUpdate()->first();
            if(!$r||(int)$r->amount_minor!==(int)$a->amount_minor)throw new OrderException('Bukti penerimaan asli tidak cocok.',409);
            $this->verifiedLines($r);
            EntityLedger::guardSourceReversal((int)$u->store_id,'ar_bank_match',(int)$r->id);
            $old=DB::table(self::TABLE)->where('reverses_id',$r->id)->first();
            if($old){
                if($old->kind!=='collection_reverse'||(int)$old->store_id!==(int)$u->store_id||(int)$old->actor_id!==(int)$u->id||$old->reason!==$reason)throw new OrderException('Reversal sudah tercatat.',409);
                $this->verifiedLines($old);return $this->project($old)+['replayed'=>true];
            }
            $opening=$this->opening($u,(int)$r->opening_authorization_id);$this->balance($u,$opening);
            if((int)$r->customer_id!==(int)$opening->customer_id)throw new OrderException('Scope reversal berubah.',409);
            return $this->append($u,$a,(int)$r->customer_id,(int)$r->opening_authorization_id,'collection_reverse',(int)$r->id,$reason);
        },3);
    }
    private function lines(string $kind,int $amount): array
    {
        if($amount<1)throw new \InvalidArgumentException('Invalid AR amount');
        return match($kind){
            'opening'=>FinanceControlPolicy::pair('accounts_receivable','receivable_opening_equity',$amount),
            'collection'=>FinanceControlPolicy::pair('collection_attestation_clearing','accounts_receivable',$amount),
            'collection_reverse'=>FinanceControlPolicy::pair('accounts_receivable','collection_attestation_clearing',$amount),
            default=>throw new \InvalidArgumentException('Invalid AR event')};
    }
    private function digest(array $r): string
    {
        return hash('sha256',json_encode([(int)$r['store_id'],(int)$r['customer_id'],(int)$r['authorization_id'],(int)$r['opening_authorization_id'],
            (int)$r['actor_id'],(int)$r['reverses_id'],$r['kind'],(int)$r['amount_minor'],$r['lines'],$r['reason']],JSON_THROW_ON_ERROR));
    }
    public function verifiedLines(object $r): array
    {
        try{
            $lines=$this->lines($r->kind,(int)$r->amount_minor);
            if($r->lines!==json_encode($lines,JSON_THROW_ON_ERROR)||!hash_equals($r->digest,$this->digest((array)$r)))throw new \InvalidArgumentException('AR digest');
            return $lines;
        }catch(\InvalidArgumentException){throw new OrderException('Integritas jurnal piutang gagal.',409);}
    }
    private function append(User $u,object $a,int $customer,int $opening,string $kind,?int $original,string $reason): array
    {
        $r=['store_id'=>$u->store_id,'customer_id'=>$customer,'authorization_id'=>$a->id,'opening_authorization_id'=>$opening,'actor_id'=>$u->id,
            'reverses_id'=>$original,'kind'=>$kind,'amount_minor'=>$a->amount_minor,'lines'=>json_encode($this->lines($kind,(int)$a->amount_minor),JSON_THROW_ON_ERROR),
            'reason'=>$reason,'created_at'=>now()];
        $r['digest']=$this->digest($r);$id=DB::table(self::TABLE)->insertGetId($r);
        if(!ActivityLogger::log('finance','receivable_'.$kind,'Jurnal piutang '.$kind,null,['entry_id'=>$id],$u))throw new OrderException('Audit piutang gagal.',503);
        return $this->project(DB::table(self::TABLE)->where('id',$id)->first())+['replayed'=>false];
    }
    private function project(object $r): array
    {
        $out=(array)$r;unset($out['digest'],$out['lines']);
        return $out+['settlement_verified'=>false];
    }
    public function listing(User $u): array
    {
        if(!FinanceAuthorizations::canRead($u))throw new OrderException('Akses piutang ditolak.',403);
        $rows=DB::table(self::TABLE)->where('store_id',$u->store_id)->orderByDesc('id')->limit(101)->get();$data=[];
        foreach($rows->take(100) as $r){$this->verifiedLines($r);$data[]=$this->project($r);}
        return ['data'=>$data,'truncated'=>$rows->count()>100];
    }
    public function aging(User $u): array
    {
        if(!FinanceAuthorizations::canRead($u))throw new OrderException('Akses aging ditolak.',403);
        return DB::transaction(function()use($u){
            $asOf=now()->toDateString();$buckets=array_fill_keys(['current','1_30','31_60','61_90','over_90','unknown_due','closed'],0);
            $rows=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('kind','opening')->orderBy('id')->limit(201)->get();
            if($rows->count()>200)throw new OrderException('Batas aging pilot terlampaui.',409);
            $out=[];$total=0;
            foreach($rows as $r){
                $this->verifiedLines($r);
                $auth=DB::table('finance_authorizations')->where('store_id',$u->store_id)->where('id',$r->authorization_id)->where('kind','receivable_opening')->where('state','approved')->first();
                if(!$auth||(int)$auth->subject_id!==(int)$r->customer_id||(int)$auth->amount_minor!==(int)$r->amount_minor)
                    throw new OrderException('Otorisasi saldo piutang tidak cocok.',409);
                $balance=$this->balance($u,$r);
                try{$bucket=EntityLedgerPolicy::aging($asOf,$auth->due_date,$balance);}
                catch(\InvalidArgumentException){throw new OrderException('Tanggal piutang tidak valid.',409);}
                if($balance>FinanceControlPolicy::MAX-$total)throw new OrderException('Saldo aging melampaui batas.',409);
                $total+=$balance;$buckets[$bucket]+=$balance;
                $out[]=['customer_id'=>(int)$r->customer_id,'authorization_id'=>(int)$r->authorization_id,'due_date'=>$auth->due_date,
                    'outstanding_minor'=>$balance,'bucket'=>$bucket];
            }
            return ['as_of'=>$asOf,'buckets'=>$buckets,'data'=>$out,'total_minor'=>$total,'scope'=>'approved_external_openings_only'];
        },3);
    }
    public function period(User $u,\App\Support\Period $p): array
    {
        if(!FinanceAuthorizations::canRead($u))throw new OrderException('Akses piutang ditolak.',403);
        $rows=DB::table(self::TABLE)->where('store_id',$u->store_id)->whereBetween('created_at',[$p->start,$p->end])->limit(1001)->get();
        $totals=['opening'=>0,'collection'=>0,'collection_reverse'=>0];$complete=$rows->count()<=1000;
        if($complete)foreach($rows as $r){
            try{$this->verifiedLines($r);if((int)$r->amount_minor>FinanceControlPolicy::MAX-$totals[$r->kind])throw new \InvalidArgumentException('Overflow');$totals[$r->kind]+=(int)$r->amount_minor;}
            catch(\InvalidArgumentException|OrderException){$complete=false;break;}
        }
        return ['complete'=>$complete,'opening_minor'=>$complete?$totals['opening']:null,'collection_minor'=>$complete?$totals['collection']:null,
            'reversal_minor'=>$complete?$totals['collection_reverse']:null,'movement_minor'=>$complete?$totals['opening']-$totals['collection']+$totals['collection_reverse']:null,
            'full_ar_balance'=>false,'settlement_verified'=>false];
    }
}
