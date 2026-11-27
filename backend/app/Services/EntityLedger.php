<?php
namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Two-person external document matching. No provider verification or cash transfer. */
final class EntityLedger
{
    private const TABLE='entity_gl_entries';
    public static function opened(int $store): bool
    {
        return DB::table(self::TABLE)->where('store_id',$store)->where('kind','entity_opening')->exists();
    }
    private function source(User $u,string $kind,int $id): object
    {
        $ap=$kind==='ap_bank_match';
        $table=$ap?'supplier_payable_entries':'receivable_gl_entries';
        $r=DB::table($table)->where('store_id',$u->store_id)->where('id',$id)->where('kind',$ap?'payment':'collection')->lockForUpdate()->first();
        if(!$r||DB::table($table)->where('reverses_id',$id)->exists())throw new OrderException('Bukti pembayaran/penerimaan tidak tersedia atau telah direversal.',409);
        if($ap)app(ProcurementAccounts::class)->verifiedLines($r);else app(ReceivableGl::class)->verifiedLines($r);
        return $r;
    }
    public function plan(User $u,array $p,?int $except=null): array
    {
        if(DB::transactionLevel()<1||(int)$p['variant_key']!==0)throw new OrderException('Scope jurnal entitas tidak valid.',409);
        $kind=$p['kind'];$id=(int)$p['subject_id'];$amount=(int)$p['amount_minor'];
        if(DB::table('finance_authorizations')->where('store_id',$u->store_id)->whereIn('kind',['entity_opening','ap_bank_match','ar_bank_match','bank_match_reverse','provider_payout','provider_payout_rev'])
            ->whereIn('state',['pending','approved'])->when($except!==null,fn($q)=>$q->where('id','!=',$except))
            ->where(fn($q)=>$q->where('document_ref',$p['document_ref'])->orWhere(fn($x)=>$x->whereIn('kind',['provider_payout','provider_payout_rev'])->where('document_sha256',$p['document_sha256']))->orWhere(fn($x)=>$x->where('kind',$kind)->where('subject_id',$id)))->exists())
            throw new OrderException('Dokumen atau sumber jurnal sudah dipakai.',409);
        try{
            if($kind==='entity_opening'){
                if($id!==(int)$u->store_id||self::opened($id)||!config('mobile_checkout.accounting_journal_enabled')||
                    DB::table('pos_credit_entries')->where('store_id',$u->store_id)->exists()||DB::table('accounting_entries')->where('store_id',$id)->exists()||
                    DB::table(self::TABLE)->where('store_id',$id)->exists())throw new OrderException('Pembukaan harus mendahului jurnal tender dan bank; tidak boleh menggandakan saldo.',409);
                return EntityLedgerPolicy::opening(json_decode($p['opening_lines']??'[]',true,512,JSON_THROW_ON_ERROR),$amount);
            }
            if($kind==='bank_match_reverse'){
                $original=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('id',$id)->whereIn('kind',['ap_bank_match','ar_bank_match'])->lockForUpdate()->first();
                if(!$original||$amount!==(int)$original->amount_minor||DB::table(self::TABLE)->where('reverses_id',$id)->exists())throw new OrderException('Jurnal bank asli tidak tersedia.',409);
                return EntityLedgerPolicy::reverse($this->verifiedLines($original));
            }
            if(!in_array($kind,['ap_bank_match','ar_bank_match'],true)||!self::opened((int)$u->store_id))throw new OrderException('Pembukaan entitas wajib sebelum matching bank.',409);
            $r=$this->source($u,$kind,$id);
            $opened=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('kind','entity_opening')->first();
            if(!$opened||$r->created_at<=$opened->created_at)throw new OrderException('Sumber bank harus setelah pembukaan entitas.',409);
            return EntityLedgerPolicy::bank($kind,$amount,(int)$r->amount_minor);
        }catch(\InvalidArgumentException|\JsonException){throw new OrderException('Nilai atau baris jurnal tidak valid.',409);}
    }
    public function post(User $u,object $a): void
    {
        if($a->state!=='approved'||(int)$a->store_id!==(int)$u->store_id)throw new OrderException('Otorisasi entitas tidak valid.',409);
        $lines=$this->plan($u,(array)$a,(int)$a->id);
        $row=['store_id'=>$u->store_id,'authorization_id'=>$a->id,'actor_id'=>$u->id,'kind'=>$a->kind,'source_id'=>$a->subject_id,
            'reverses_id'=>$a->kind==='bank_match_reverse'?$a->subject_id:null,'amount_minor'=>$a->amount_minor,
            'lines'=>json_encode($lines,JSON_THROW_ON_ERROR),'created_at'=>now()];
        $row['digest']=$this->digest($row);$id=DB::table(self::TABLE)->insertGetId($row);
        if(!ActivityLogger::log('finance','entity_'.$a->kind,'Jurnal entitas '.$a->kind,null,['entry_id'=>$id],$u))throw new OrderException('Audit jurnal entitas gagal.',503);
    }
    private function digest(array $r): string
    {
        return hash('sha256',json_encode([(int)$r['store_id'],(int)$r['authorization_id'],(int)$r['actor_id'],$r['kind'],
            (int)$r['source_id'],(int)$r['reverses_id'],(int)$r['amount_minor'],$r['lines']],JSON_THROW_ON_ERROR));
    }
    public function verifiedLines(object $r): array
    {
        try{
            if(!hash_equals($r->digest,$this->digest((array)$r)))throw new \InvalidArgumentException('Digest');
            $lines=json_decode($r->lines,true,512,JSON_THROW_ON_ERROR);$amount=(int)$r->amount_minor;
            $auth=DB::table('finance_authorizations')->where('store_id',$r->store_id)->where('id',$r->authorization_id)->where('state','approved')->first();
            if(!$auth||$auth->kind!==$r->kind||(int)$auth->subject_id!==(int)$r->source_id||(int)$auth->amount_minor!==$amount||
                (int)$auth->decided_by!==(int)$r->actor_id)throw new \InvalidArgumentException('Authorization');
            if($r->kind==='entity_opening')$expected=EntityLedgerPolicy::opening(json_decode($auth->opening_lines,true,512,JSON_THROW_ON_ERROR),$amount);
            elseif(in_array($r->kind,['ap_bank_match','ar_bank_match'],true)){
                $ap=$r->kind==='ap_bank_match';$table=$ap?'supplier_payable_entries':'receivable_gl_entries';
                $source=DB::table($table)->where('store_id',$r->store_id)->where('id',$r->source_id)->where('kind',$ap?'payment':'collection')->first();
                if(!$source)throw new \InvalidArgumentException('Missing bank source');
                if($ap)app(ProcurementAccounts::class)->verifiedLines($source);else app(ReceivableGl::class)->verifiedLines($source);
                if(DB::table($table)->where('reverses_id',$source->id)->exists()&&!DB::table(self::TABLE)->where('reverses_id',$r->id)->exists())
                    throw new \InvalidArgumentException('Reversed source with unmatched bank reversal');
                $expected=EntityLedgerPolicy::bank($r->kind,$amount,(int)$source->amount_minor);
            }
            elseif($r->kind==='bank_match_reverse'){
                $o=DB::table(self::TABLE)->where('store_id',$r->store_id)->where('id',$r->reverses_id)->whereIn('kind',['ap_bank_match','ar_bank_match'])->first();
                if(!$o||(int)$r->source_id!==(int)$o->id||$amount!==(int)$o->amount_minor)throw new \InvalidArgumentException('Original');
                $expected=EntityLedgerPolicy::reverse($this->verifiedLines($o));
            }else throw new \InvalidArgumentException('Kind');
            if($lines!==$expected)throw new \InvalidArgumentException('Lines');
            return $lines;
        }catch(\InvalidArgumentException|\JsonException){throw new OrderException('Integritas jurnal entitas gagal.',409);}
    }
    public static function guardSourceReversal(int $store,string $kind,int $source): void
    {
        $r=DB::table(self::TABLE)->where('store_id',$store)->where('kind',$kind)->where('source_id',$source)->first();
        if($r&&!DB::table(self::TABLE)->where('reverses_id',$r->id)->exists())
            throw new OrderException('Reverse matching bank terlebih dahulu.',409);
    }
    public function listing(User $u): array
    {
        if(!FinanceAuthorizations::canRead($u))throw new OrderException('Akses jurnal ditolak.',403);
        $rows=DB::table(self::TABLE)->where('store_id',$u->store_id)->orderByDesc('id')->limit(101)->get();
        $out=[];foreach($rows->take(100) as $r){$lines=$this->verifiedLines($r);$out[]=['id'=>(int)$r->id,'kind'=>$r->kind,'source_id'=>(int)$r->source_id,
            'authorization_id'=>(int)$r->authorization_id,'amount_minor'=>(int)$r->amount_minor,'lines'=>$lines,'created_at'=>$r->created_at];}
        return ['data'=>$out,'truncated'=>$rows->count()>100];
    }
}
