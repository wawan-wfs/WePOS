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
        if(DB::transactionLevel()<1||!config('mobile_checkout.supplier_payable_enabled')||!in_array($auth->kind,['supplier_invoice','supplier_invoice_partial'],true)||
            $auth->state!=='approved'||(int)$auth->store_id!==(int)$u->store_id||(int)$auth->supplier_id!==$receipt['supplier_id']||
            (int)$auth->subject_id!==$receipt['batch_id'])throw new OrderException('Scope invoice tidak valid.',409);
        if($auth->kind==='supplier_invoice_partial'){
            $m=app(PartialInvoices::class)->plan($u,(array)$auth,(int)$auth->id);
            $lines=PartialInvoicePolicy::posting($m['goods_minor'],$m['tax_minor'],$m['freight_minor'],$m['total_minor']);
            $this->append($u,$auth,'invoice',(int)$auth->id,$receipt['batch_id'],$lines,'Invoice parsial disetujui',null);return;
        }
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
            if($a->credit_allocations!==null)return $this->allocatedCredit($u,$a,$action,$reason);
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
                $invoice=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('authorization_id',$original->invoice_authorization_id)->where('kind','invoice')->lockForUpdate()->first();
                if(!$invoice||(int)$invoice->supplier_id!==(int)$original->supplier_id||(int)$invoice->receipt_batch_id!==(int)$original->receipt_batch_id)throw new OrderException('Invoice asli tidak cocok.',409);
                $this->outstanding($u,$invoice);
                return $this->append($u,$a,$kind,(int)$original->invoice_authorization_id,(int)$original->receipt_batch_id,$lines,$reason,(int)$original->id);
            }
            if(!config('mobile_checkout.supplier_payable_enabled'))throw new OrderException('Pilot payable nonaktif.',409);
            app(FinanceAuthorizations::class)->verifyApproved($u,$a);
            $return=DB::table('supplier_return_batches')->where('store_id',$u->store_id)->where('id',$a->subject_id)->where('state','approved')->first();
            if(!$return||(int)$return->supplier_id!==(int)$a->supplier_id)throw new OrderException('Scope retur tidak valid.',409);
            $invoice=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('supplier_id',$a->supplier_id)
                ->where('receipt_batch_id',$return->receipt_batch_id)->where('kind','invoice')->lockForUpdate()->first();
            if(!$invoice)throw new OrderException('Invoice penerimaan belum diposting.',409);
            if(DB::table('finance_authorizations')->where('store_id',$u->store_id)->where('subject_id',$return->receipt_batch_id)->where('kind','supplier_invoice_partial')->where('state','approved')->exists())
                throw new OrderException('Kredit atas invoice parsial memerlukan pemetaan baris retur ke invoice asli.',409);
            $this->verifiedLines($invoice);
            $balance=$this->outstanding($u,$invoice);
            try{$lines=ProcurementPostingPolicy::credit($balance,0,(int)$a->amount_minor);}
            catch(\InvalidArgumentException){throw new OrderException('Kredit melebihi saldo invoice.',409);}
            return $this->append($u,$a,$kind,(int)$invoice->authorization_id,(int)$return->receipt_batch_id,$lines,$reason,null);
        },3);
    }

    private function allocatedCredit(User $u,object $a,string $action,string $reason): array
    {
        $mapping=app(PartialCreditAllocations::class)->mapping((int)$u->store_id,(array)$a);
        $kind=$action==='apply'?'credit_apply':'credit_reverse';
        $prior=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('authorization_id',$a->id)->where('kind',$kind)->orderBy('invoice_authorization_id')->get();
        if($prior->isNotEmpty()){
            if($prior->count()!==count($mapping))throw new OrderException('Histori alokasi tidak lengkap.',409);
            $out=[];foreach($prior as $p){
                if((int)$p->actor_id!==(int)$u->id||$p->reason!==$reason)throw new OrderException('Alokasi sudah tercatat.',409);
                $this->verifiedLines($p);$out[]=$this->project($p);
            }
            return ['entries'=>$out,'amount_minor'=>(int)$a->amount_minor,'replayed'=>true,'settlement_verified'=>false];
        }
        if($action==='apply'){
            app(FinanceAuthorizations::class)->verifyApproved($u,$a);
        }
        $out=[];
        foreach($mapping as $id=>$allocation){
            $amount=array_sum(array_column($allocation,'amount_minor'));
            $invoice=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('authorization_id',$id)->where('kind','invoice')->lockForUpdate()->first();
            if(!$invoice||(int)$invoice->supplier_id!==(int)$a->supplier_id)throw new OrderException('Invoice asli tidak cocok.',409);
            $balance=$this->outstanding($u,$invoice);
            $slice=clone $a;$slice->amount_minor=$amount;$original=null;
            if($action==='apply'){
                try{$lines=ProcurementPostingPolicy::credit($balance,0,$amount);}
                catch(\InvalidArgumentException){throw new OrderException('Alokasi melebihi saldo invoice.',409);}
            }else{
                $o=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('authorization_id',$a->id)->where('kind','credit_apply')->where('invoice_authorization_id',$id)->lockForUpdate()->first();
                if(!$o||(int)$o->amount_minor!==$amount)throw new OrderException('Alokasi awal tidak ditemukan.',409);
                $original=(int)$o->id;$lines=ProcurementPostingPolicy::reverseCredit($this->verifiedLines($o),$amount);
            }
            $out[]=$this->append($u,$slice,$kind,$id,(int)$invoice->receipt_batch_id,$lines,$reason,$original);
        }
        return ['entries'=>$out,'amount_minor'=>(int)$a->amount_minor,'replayed'=>false,'settlement_verified'=>false];
    }

    public function balance(User $u,object $invoice): int{return $this->outstanding($u,$invoice);}

    public function expenseCorrection(User $u,object $a): void
    {
        if($a->state!=='approved'||(int)$a->store_id!==(int)$u->store_id)throw new OrderException('Otorisasi koreksi tidak valid.',409);
        $p=app(in_array($a->kind,['supplier_expense_debit','supplier_expense_debit_rev'],true)?InvoiceDebitAdjustments::class:InvoiceExpenseCredits::class)->plan($u,(array)$a,(int)$a->id);
        if($p['supplier_id']!==(int)$a->supplier_id)throw new OrderException('Supplier koreksi berubah.',409);
        $this->append($u,$a,$p['kind'],$p['invoice_id'],$p['receipt_batch_id'],$p['lines'],'Koreksi biaya invoice disetujui',$p['reverses_id']);
    }

    private function outstanding(User $u,object $invoice): int
    {
        $this->verifiedLines($invoice);
        $rows=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('invoice_authorization_id',$invoice->authorization_id)
            ->where('kind','!=','invoice')->orderBy('id')->limit(1001)->lockForUpdate()->get();
        $events=[];
        foreach($rows as $r){
            $this->verifiedLines($r);
            if((int)$r->supplier_id!==(int)$invoice->supplier_id||(int)$r->receipt_batch_id!==(int)$invoice->receipt_batch_id)
                throw new OrderException('Scope payable tidak cocok.',409);
            $events[]=['id'=>(int)$r->id,'kind'=>$r->kind,'amount_minor'=>(int)$r->amount_minor,'reverses_id'=>$r->reverses_id===null?null:(int)$r->reverses_id];
        }
        try{return FinanceControlPolicy::outstanding((int)$invoice->amount_minor,$events);}
        catch(\InvalidArgumentException){throw new OrderException('Histori payable tidak konsisten atau melebihi batas.',409);}
    }

    public function invoiceForPayment(User $u,int $id,int $amount): object
    {
        if(DB::transactionLevel()<1||$amount<1)throw new OrderException('Transaksi bukti pembayaran wajib.',409);
        $invoice=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('authorization_id',$id)->where('kind','invoice')->lockForUpdate()->first();
        if(!$invoice||$amount>$this->outstanding($u,$invoice))throw new OrderException('Pembayaran melebihi saldo invoice atau invoice tidak tersedia.',409);
        return $invoice;
    }

    public function payment(User $u,object $a): void
    {
        if(!config('mobile_checkout.supplier_payment_enabled')||$a->kind!=='supplier_payment'||$a->state!=='approved'||(int)$a->store_id!==(int)$u->store_id)
            throw new OrderException('Bukti pembayaran tidak diizinkan.',409);
        $invoice=$this->invoiceForPayment($u,(int)$a->subject_id,(int)$a->amount_minor);
        if((int)$a->supplier_id!==(int)$invoice->supplier_id)throw new OrderException('Supplier berubah.',409);
        $this->append($u,$a,'payment',(int)$invoice->authorization_id,(int)$invoice->receipt_batch_id,
            FinanceControlPolicy::pair('supplier_payable','payment_attestation_clearing',(int)$a->amount_minor),'Bukti pembayaran eksternal ditinjau operator',null);
    }

    public function reversePayment(User $u,int $id,string $reason): array
    {
        return DB::transaction(function()use($u,$id,$reason){
            $u=PosWriteGuard::operator($u);$store=Store::whereKey($u->store_id)->lockForUpdate()->firstOrFail();$u->setRelation('store',$store);
            if(!FinanceAuthorizations::canDraft($u)||!$u->hasRole('owner')||$store->currency!=='IDR')throw new OrderException('Akses pembayaran ditolak.',403);
            $reason=trim($reason);if($reason==='')throw new OrderException('Alasan reversal wajib.',422);
            $a=DB::table('finance_authorizations')->where('store_id',$u->store_id)->where('id',$id)->where('kind','supplier_payment')->where('state','approved')->lockForUpdate()->first();
            if(!$a||(int)$a->requested_by===(int)$u->id)throw new OrderException('Otorisasi berbeda wajib.',403);
            $original=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('authorization_id',$id)->where('kind','payment')->lockForUpdate()->first();
            if(!$original||(int)$original->amount_minor!==(int)$a->amount_minor||(int)$original->supplier_id!==(int)$a->supplier_id)throw new OrderException('Pembayaran awal tidak cocok.',409);
            $this->verifiedLines($original);
            EntityLedger::guardSourceReversal((int)$u->store_id,'ap_bank_match',(int)$original->id);
            $old=DB::table(self::TABLE)->where('reverses_id',$original->id)->first();
            if($old){
                if($old->kind!=='payment_reverse'||(int)$old->store_id!==(int)$u->store_id||(int)$old->actor_id!==(int)$u->id||$old->reason!==$reason)throw new OrderException('Reversal sudah tercatat.',409);
                $this->verifiedLines($old);return $this->project($old)+['replayed'=>true];
            }
            $invoice=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('authorization_id',$original->invoice_authorization_id)->where('kind','invoice')->lockForUpdate()->first();
            if(!$invoice)throw new OrderException('Invoice awal hilang.',409);
            $this->outstanding($u,$invoice);
            return $this->append($u,$a,'payment_reverse',(int)$original->invoice_authorization_id,(int)$original->receipt_batch_id,
                FinanceControlPolicy::pair('payment_attestation_clearing','supplier_payable',(int)$a->amount_minor),$reason,(int)$original->id);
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

    public function verifiedLines(object $r): array
    {
        try{
            if(!hash_equals($r->digest,$this->digest((array)$r)))throw new \InvalidArgumentException('Digest mismatch');
            $l=json_decode($r->lines,true,512,JSON_THROW_ON_ERROR);$amount=(int)$r->amount_minor;
            $partial=$r->kind==='invoice'&&DB::table('finance_authorizations')->where('store_id',$r->store_id)->where('id',$r->authorization_id)->where('kind','supplier_invoice_partial')->exists();
            $expected=$partial?app(PartialInvoices::class)->verifiedPosting($r):match($r->kind){
                'invoice'=>ProcurementPostingPolicy::invoice($amount,$amount),
                'credit_apply'=>ProcurementPostingPolicy::credit($amount,0,$amount),
                'credit_reverse'=>ProcurementPostingPolicy::reverseCredit(ProcurementPostingPolicy::credit($amount,0,$amount),$amount),
                'payment'=>FinanceControlPolicy::pair('supplier_payable','payment_attestation_clearing',$amount),
                'payment_reverse'=>FinanceControlPolicy::pair('payment_attestation_clearing','supplier_payable',$amount),
                'expense_credit','expense_reverse'=>app(InvoiceExpenseCredits::class)->verifiedPosting($r),
                'expense_debit','expense_debit_reverse'=>app(InvoiceDebitAdjustments::class)->verifiedPosting($r),
                default=>throw new \InvalidArgumentException('Unknown entry')};
            if(in_array($r->kind,['credit_apply','credit_reverse'],true)){
                $auth=DB::table('finance_authorizations')->where('store_id',$r->store_id)->where('id',$r->authorization_id)->where('kind','supplier_credit')->where('state','approved')->first();
                if(!$auth||(int)$auth->supplier_id!==(int)$r->supplier_id)throw new \InvalidArgumentException('Credit authorization');
                if($auth->credit_allocations!==null){
                    $m=app(PartialCreditAllocations::class)->mapping((int)$r->store_id,(array)$auth);
                    if(array_sum(array_column($m[(int)$r->invoice_authorization_id]??[],'amount_minor'))!==$amount)throw new \InvalidArgumentException('Credit allocation');
                }elseif((int)$auth->amount_minor!==$amount)throw new \InvalidArgumentException('Credit amount');
            }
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
        $totals=['invoice'=>0,'credit_apply'=>0,'credit_reverse'=>0,'payment'=>0,'payment_reverse'=>0,'expense_credit'=>0,'expense_reverse'=>0,'expense_debit'=>0,'expense_debit_reverse'=>0];$complete=$rows->count()<=1000;
        if($complete)foreach($rows as $r){
            try{$this->verifiedLines($r);if((int)$r->amount_minor>AccountingPolicy::MAX-$totals[$r->kind])throw new \InvalidArgumentException('Overflow');$totals[$r->kind]+=(int)$r->amount_minor;}
            catch(\InvalidArgumentException|OrderException){$complete=false;break;}
        }
        return ['complete'=>$complete,'invoice_minor'=>$complete?$totals['invoice']:null,'credit_minor'=>$complete?$totals['credit_apply']:null,
            'reversal_minor'=>$complete?$totals['credit_reverse']:null,'payment_minor'=>$complete?$totals['payment']:null,'payment_reversal_minor'=>$complete?$totals['payment_reverse']:null,'expense_credit_minor'=>$complete?$totals['expense_credit']:null,'expense_reverse_minor'=>$complete?$totals['expense_reverse']:null,'expense_debit_minor'=>$complete?$totals['expense_debit']:null,'expense_debit_reverse_minor'=>$complete?$totals['expense_debit_reverse']:null,'movement_minor'=>$complete?$totals['invoice']-$totals['credit_apply']+$totals['credit_reverse']-$totals['payment']+$totals['payment_reverse']-$totals['expense_credit']+$totals['expense_reverse']+$totals['expense_debit']-$totals['expense_debit_reverse']:null,
            'full_ap_balance'=>false,'settlement_verified'=>false];
    }
}
