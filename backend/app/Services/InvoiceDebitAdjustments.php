<?php
namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Supplemental nonrecoverable tax/freight charges. No goods-price, quantity, inventory or bank mutation. */
final class InvoiceDebitAdjustments
{
    private function originalInvoice(int $store,int $id,bool $lock=false): object
    {
        $r=DB::table('supplier_payable_entries')->where('store_id',$store)->where('authorization_id',$id)->where('kind','invoice')->when($lock,fn($q)=>$q->lockForUpdate())->first();
        if(!$r)throw new OrderException('Invoice asli tidak tersedia.',409);
        app(ProcurementAccounts::class)->verifiedLines($r);
        return $r;
    }
    private function approval(object $r): object
    {
        $kind=$r->kind==='expense_debit'?'supplier_expense_debit':'supplier_expense_debit_rev';
        $a=DB::table('finance_authorizations')->where('store_id',$r->store_id)->where('id',$r->authorization_id)->where('kind',$kind)->where('state','approved')->first();
        if(!$a||(int)$a->supplier_id!==(int)$r->supplier_id||(int)$a->amount_minor!==(int)$r->amount_minor||
            (int)$a->decided_by!==(int)$r->actor_id||(int)$a->subject_id!==($r->kind==='expense_debit'?(int)$r->invoice_authorization_id:(int)$r->reverses_id))
            throw new \InvalidArgumentException('Adjustment authorization');
        FinanceAuthorizations::assertFingerprint($a);return $a;
    }
    public function verifiedPosting(object $r): array
    {
        $a=$this->approval($r);$inv=$this->originalInvoice((int)$r->store_id,(int)$r->invoice_authorization_id);
        if((int)$inv->supplier_id!==(int)$r->supplier_id||(int)$inv->receipt_batch_id!==(int)$r->receipt_batch_id)throw new \InvalidArgumentException('Invoice scope');
        $reverse=$r->kind==='expense_debit_reverse';
        if($reverse){
            $o=DB::table('supplier_payable_entries')->where('store_id',$r->store_id)->where('id',$r->reverses_id)->where('kind','expense_debit')->first();
            if(!$o||(int)$o->invoice_authorization_id!==(int)$r->invoice_authorization_id||(int)$o->amount_minor!==(int)$r->amount_minor)
                throw new \InvalidArgumentException('Original adjustment');
            $oa=$this->approval($o);
            if((int)$oa->tax_minor!==(int)$a->tax_minor||(int)$oa->freight_minor!==(int)$a->freight_minor)throw new \InvalidArgumentException('Component reversal');
        }elseif($r->reverses_id!==null)throw new \InvalidArgumentException('Unexpected reversal');
        return InvoiceExpenseCreditPolicy::lines((int)$a->tax_minor,(int)$a->freight_minor,(int)$a->amount_minor,!$reverse);
    }
    public function plan(User $u,array $p,?int $except=null): array
    {
        $store=(int)$u->store_id;$reverse=$p['kind']==='supplier_expense_debit_rev';$id=(int)$p['subject_id'];
        if(DB::transactionLevel()<1||(int)$p['variant_key']!==0||(!$reverse&&(!config('mobile_checkout.invoice_debit_adjustment_enabled')||!config('mobile_checkout.supplier_payable_enabled'))))
            throw new OrderException('Pilot debit adjustment tidak aktif atau scope invalid.',409);
        $old=null;
        if($reverse){
            $old=DB::table('supplier_payable_entries')->where('store_id',$store)->where('id',$id)->where('kind','expense_debit')->lockForUpdate()->first();
            if(!$old||DB::table('supplier_payable_entries')->where('reverses_id',$id)->exists())throw new OrderException('Debit adjustment asli tidak tersedia.',409);
            $id=(int)$old->invoice_authorization_id;
        }
        $inv=$this->originalInvoice($store,$id,true);$amount=(int)$p['amount_minor'];$tax=(int)($p['tax_minor']??0);$freight=(int)($p['freight_minor']??0);
        if(DB::table('finance_authorizations')->where('store_id',$store)->where('supplier_id',$inv->supplier_id)
            ->whereIn('kind',['supplier_invoice','supplier_invoice_partial','supplier_expense_credit','supplier_expense_reverse','supplier_expense_debit','supplier_expense_debit_rev'])
            ->whereIn('state',['pending','approved'])->when($except!==null,fn($q)=>$q->where('id','!=',$except))
            ->where(fn($q)=>$q->where('document_ref',$p['document_ref'])->orWhere('document_sha256',$p['document_sha256']))->exists())
            throw new OrderException('Dokumen biaya sudah digunakan.',409);
        try{
            $lines=InvoiceExpenseCreditPolicy::lines($tax,$freight,$amount,!$reverse);
            $balance=app(ProcurementAccounts::class)->balance($u,$inv);
            if($reverse){
                $oa=$this->approval($old);
                if((int)$oa->tax_minor!==$tax||(int)$oa->freight_minor!==$freight||(int)$old->amount_minor!==$amount||$amount>$balance)
                    throw new \InvalidArgumentException('Reverse applied payments before debit adjustment');
            }else{
                // Replay including proposed entry: bound total principal, not just current outstanding.
                $events=DB::table('supplier_payable_entries')->where('store_id',$store)->where('invoice_authorization_id',$id)->where('kind','!=','invoice')->orderBy('id')->limit(1001)->get();
                $project=$events->map(fn($r)=>['id'=>(int)$r->id,'kind'=>$r->kind,'amount_minor'=>(int)$r->amount_minor,'reverses_id'=>$r->reverses_id===null?null:(int)$r->reverses_id])->all();
                $project[]=['id'=>(int)($events->last()->id??0)+1,'kind'=>'expense_debit','amount_minor'=>$amount,'reverses_id'=>null];
                FinanceControlPolicy::outstanding((int)$inv->amount_minor,$project);
            }
            return ['supplier_id'=>(int)$inv->supplier_id,'invoice_id'=>$id,'receipt_batch_id'=>(int)$inv->receipt_batch_id,
                'kind'=>$reverse?'expense_debit_reverse':'expense_debit','lines'=>$lines,'reverses_id'=>$old?->id];
        }catch(\InvalidArgumentException){throw new OrderException('Nilai debit adjustment atau reversal tidak valid.',409);}
    }
}
