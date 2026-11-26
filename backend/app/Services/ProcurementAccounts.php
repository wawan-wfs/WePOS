<?php
namespace App\Services;

use App\Models\{Store,User};
use Illuminate\Support\Facades\DB;

/** Matched receipt payable pilot. No payment, tax, freight, FX or bank settlement. */
final class ProcurementAccounts
{
    private const TABLE='supplier_payable_entries';
    public function invoice(User $u,object $auth,array $receipt): void
    {
        if(DB::transactionLevel()<1||!config('mobile_checkout.supplier_payable_enabled')||$auth->kind!=='supplier_invoice'||
            $auth->state!=='approved'||(int)$auth->store_id!==(int)$u->store_id||(int)$auth->supplier_id!==$receipt['supplier_id']||
            (int)$auth->subject_id!==$receipt['batch_id'])throw new OrderException('Scope invoice tidak valid.',409);
        try{$lines=ProcurementPostingPolicy::invoice($receipt['total_minor'],(int)$auth->amount_minor);}
        catch(\InvalidArgumentException){throw new OrderException('Invoice tidak cocok dengan total penerimaan.',409);}
        $this->append($u,$auth,'invoice',(int)$auth->id,$receipt['batch_id'],$lines,'Invoice disetujui dan dicocokkan',null);
    }

    public function credit(User $u,int $authorization,string $action,string $reason): array
    {
        return DB::transaction(function()use($u,$authorization,$action,$reason){
            $u=PosWriteGuard::operator($u);$store=Store::whereKey($u->store_id)->lockForUpdate()->firstOrFail();
            $u->setRelation('store',$store);
            if(!FinanceAuthorizations::canDraft($u)||!$u->hasRole('owner')||$store->currency!=='IDR')throw new OrderException('Akses payable ditolak.',403);
            $reason=trim($reason);
            if($reason===''||!in_array($action,['apply','reverse'],true))throw new OrderException('Keputusan tidak valid.',422);
            $a=DB::table('finance_authorizations')->where('store_id',$u->store_id)->where('id',$authorization)->where('kind','supplier_credit')->where('state','approved')->lockForUpdate()->first();
            if(!$a||(int)$a->requested_by===(int)$u->id)throw new OrderException('Dokumen kredit disetujui oleh operator berbeda diperlukan.',409);
            $kind=$action==='apply'?'credit_apply':'credit_reverse';
            $prior=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('authorization_id',$authorization)->where('kind',$kind)->first();
            if($prior){
                if((int)$prior->actor_id!==(int)$u->id||$prior->reason!==$reason)throw new OrderException('Peristiwa kredit sudah tercatat.',409);
                $this->verifiedLines($prior);
                return $this->project($prior)+['replayed'=>true];
            }
            $original=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('authorization_id',$authorization)->where('kind','credit_apply')->lockForUpdate()->first();
            if($action==='reverse'){
                if(!$original)throw new OrderException('Aplikasi kredit awal tidak ditemukan.',409);
                try{$lines=ProcurementPostingPolicy::reverseCredit($this->verifiedLines($original),(int)$original->amount_minor);}
                catch(\InvalidArgumentException){throw new OrderException('Bukti kredit awal tidak valid.',409);}
                if((int)$original->amount_minor!==(int)$a->amount_minor||(int)$original->supplier_id!==(int)$a->supplier_id)
                    throw new OrderException('Dokumen kredit berubah.',409);
                return $this->append($u,$a,$kind,(int)$original->invoice_authorization_id,(int)$original->receipt_batch_id,$lines,$reason,(int)$original->id);
            }
            if(!config('mobile_checkout.supplier_payable_enabled'))throw new OrderException('Pilot payable nonaktif.',409);
            app(FinanceAuthorizations::class)->verifyApproved($u,$a);
            $return=DB::table('supplier_return_batches')->where('store_id',$u->store_id)->where('id',$a->subject_id)->where('state','approved')->first();
            if(!$return||(int)$return->supplier_id!==(int)$a->supplier_id)throw new OrderException('Scope retur tidak valid.',409);
            $invoice=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('supplier_id',$a->supplier_id)
                ->where('receipt_batch_id',$return->receipt_batch_id)->where('kind','invoice')->lockForUpdate()->first();
            if(!$invoice)throw new OrderException('Invoice penerimaan belum diposting.',409);
            $this->verifiedLines($invoice);
            $history=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('invoice_authorization_id',$invoice->authorization_id)
                ->whereIn('kind',['credit_apply','credit_reverse'])->orderBy('id')->limit(1001)->get();
            if($history->count()>1000)throw new OrderException('Riwayat kredit melebihi batas pilot.',409);
            $applied=0;$applications=[];
            foreach($history as $h){
                $this->verifiedLines($h);
                if((int)$h->supplier_id!==(int)$invoice->supplier_id||(int)$h->receipt_batch_id!==(int)$invoice->receipt_batch_id)
                    throw new OrderException('Scope histori kredit tidak cocok.',409);
                if($h->kind==='credit_apply'){$applications[$h->id]=(int)$h->amount_minor;$applied+=(int)$h->amount_minor;}
                else{
                    if(($applications[$h->reverses_id]??null)!==(int)$h->amount_minor)throw new OrderException('Reversal kredit tidak cocok.',409);
                    unset($applications[$h->reverses_id]);$applied-=(int)$h->amount_minor;
                }
                if($applied<0||$applied>(int)$invoice->amount_minor)throw new OrderException('Saldo invoice tidak konsisten.',409);
            }
            try{$lines=ProcurementPostingPolicy::credit((int)$invoice->amount_minor,$applied,(int)$a->amount_minor);}
            catch(\InvalidArgumentException){throw new OrderException('Kredit melebihi saldo invoice.',409);}
            return $this->append($u,$a,$kind,(int)$invoice->authorization_id,(int)$return->receipt_batch_id,$lines,$reason,null);
        },3);
    }

    private function append(User $u,object $a,string $kind,int $invoice,int $receipt,array $lines,string $reason,?int $reverses): array
    {
        $data=['store_id'=>$u->store_id,'supplier_id'=>$a->supplier_id,'receipt_batch_id'=>$receipt,
            'authorization_id'=>$a->id,'invoice_authorization_id'=>$invoice,'actor_id'=>$u->id,'reverses_id'=>$reverses,
            'kind'=>$kind,'amount_minor'=>$a->amount_minor,'lines'=>json_encode($lines,JSON_THROW_ON_ERROR),
            'reason'=>$reason,'created_at'=>now()];
        $data['digest']=$this->digest($data);
        $id=DB::table(self::TABLE)->insertGetId($data);
        if(!ActivityLogger::log('finance','payable_'.$kind,'Jurnal payable '.$kind,null,['entry_id'=>$id],$u))
            throw new OrderException('Audit payable gagal.',503);
        return $this->project(DB::table(self::TABLE)->where('id',$id)->first())+['replayed'=>false];
    }

    private function digest(array $r): string
    {
        return hash('sha256',json_encode([(int)$r['store_id'],(int)$r['supplier_id'],(int)$r['receipt_batch_id'],
            (int)$r['authorization_id'],(int)$r['invoice_authorization_id'],(int)$r['actor_id'],(int)$r['reverses_id'],
            $r['kind'],(int)$r['amount_minor'],$r['lines'],$r['reason']],JSON_THROW_ON_ERROR));
    }

    private function verifiedLines(object $r): array
    {
        try{
            if(!hash_equals($r->digest,$this->digest((array)$r)))throw new \InvalidArgumentException('Digest mismatch');
            $l=json_decode($r->lines,true,512,JSON_THROW_ON_ERROR);$amount=(int)$r->amount_minor;
            $expected=match($r->kind){
                'invoice'=>ProcurementPostingPolicy::invoice($amount,$amount),
                'credit_apply'=>ProcurementPostingPolicy::credit($amount,0,$amount),
                'credit_reverse'=>ProcurementPostingPolicy::reverseCredit(ProcurementPostingPolicy::credit($amount,0,$amount),$amount),
                default=>throw new \InvalidArgumentException('Unknown entry')};
            if($l!==$expected)throw new \InvalidArgumentException('Invalid lines');
            return $l;
        }catch(\InvalidArgumentException|\JsonException){throw new OrderException('Integritas jurnal payable gagal.',409);}
    }
    private function project(object $r): array
    {
        return ['id'=>(int)$r->id,'kind'=>$r->kind,'supplier_id'=>(int)$r->supplier_id,
            'authorization_id'=>(int)$r->authorization_id,'invoice_authorization_id'=>(int)$r->invoice_authorization_id,
            'receipt_batch_id'=>(int)$r->receipt_batch_id,'amount_minor'=>(int)$r->amount_minor,
            'reverses_id'=>$r->reverses_id===null?null:(int)$r->reverses_id,'reason'=>$r->reason,'created_at'=>$r->created_at,
            'settlement_verified'=>false];
    }
    public function listing(User $u): array
    {
        if(!FinanceAuthorizations::canRead($u))throw new OrderException('Akses payable ditolak.',403);
        $rows=DB::table(self::TABLE)->where('store_id',$u->store_id)->orderByDesc('id')->limit(101)->get();
        $out=[];foreach($rows->take(100) as $r){$this->verifiedLines($r);$out[]=$this->project($r);}
        return ['data'=>$out,'truncated'=>$rows->count()>100];
    }
    public function period(User $u,\App\Support\Period $p): array
    {
        if(!FinanceAuthorizations::canRead($u))throw new OrderException('Akses payable ditolak.',403);
        $rows=DB::table(self::TABLE)->where('store_id',$u->store_id)->whereBetween('created_at',[$p->start,$p->end])->orderBy('id')->limit(1001)->get();
        $totals=['invoice'=>0,'credit_apply'=>0,'credit_reverse'=>0];$complete=$rows->count()<=1000;
        if($complete)foreach($rows as $r){
            try{$this->verifiedLines($r);if((int)$r->amount_minor>AccountingPolicy::MAX-$totals[$r->kind])throw new \InvalidArgumentException('Overflow');$totals[$r->kind]+=(int)$r->amount_minor;}
            catch(\InvalidArgumentException|OrderException){$complete=false;break;}
        }
        return ['complete'=>$complete,'invoice_minor'=>$complete?$totals['invoice']:null,'credit_minor'=>$complete?$totals['credit_apply']:null,
            'reversal_minor'=>$complete?$totals['credit_reverse']:null,'movement_minor'=>$complete?$totals['invoice']-$totals['credit_apply']+$totals['credit_reverse']:null,
            'full_ap_balance'=>false,'settlement_verified'=>false];
    }
}
