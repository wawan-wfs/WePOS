<?php
namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Only reductions of originally posted expense, not tax reclaim, inventory valuation or bank payout. */
final class InvoiceExpenseCredits
{
    private function source(int $store,int $id,bool $lock=false): array
    {
        $a=DB::table('finance_authorizations')->where('store_id',$store)->where('id',$id)->where('kind','supplier_invoice_partial')->where('state','approved')->first();
        $r=DB::table('supplier_payable_entries')->where('store_id',$store)->where('authorization_id',$id)->where('kind','invoice')->when($lock,fn($q)=>$q->lockForUpdate())->first();
        if(!$a||!$r)throw new OrderException('Invoice parsial asli diperlukan.',409);
        app(PartialInvoices::class)->verifiedPosting($r);
        return [$a,$r];
    }
    private function auth(object $r): object
    {
        $kind=$r->kind==='expense_credit'?'supplier_expense_credit':'supplier_expense_reverse';
        $a=DB::table('finance_authorizations')->where('store_id',$r->store_id)->where('id',$r->authorization_id)->where('kind',$kind)->where('state','approved')->first();
        if(!$a||(int)$a->amount_minor!==(int)$r->amount_minor||(int)$a->supplier_id!==(int)$r->supplier_id||(int)$a->decided_by!==(int)$r->actor_id||
            (int)$a->subject_id!==($r->kind==='expense_credit'?(int)$r->invoice_authorization_id:(int)$r->reverses_id))
            throw new \InvalidArgumentException('Expense authorization');
        FinanceAuthorizations::assertFingerprint($a);
        return $a;
    }
    public function verifiedPosting(object $r): array
    {
        $a=$this->auth($r);[$inv,$entry]=$this->source((int)$r->store_id,(int)$r->invoice_authorization_id);
        if((int)$r->supplier_id!==(int)$inv->supplier_id||(int)$r->receipt_batch_id!==(int)$entry->receipt_batch_id)throw new \InvalidArgumentException('Expense source scope');
        if($r->kind==='expense_reverse'){
            $original=DB::table('supplier_payable_entries')->where('store_id',$r->store_id)->where('id',$r->reverses_id)->where('kind','expense_credit')->first();
            if(!$original||(int)$original->invoice_authorization_id!==(int)$r->invoice_authorization_id)throw new \InvalidArgumentException('Expense original');
            $oa=$this->auth($original);
            if((int)$oa->tax_minor!==(int)$a->tax_minor||(int)$oa->freight_minor!==(int)$a->freight_minor)throw new \InvalidArgumentException('Expense reversal component');
        }elseif($r->reverses_id!==null)throw new \InvalidArgumentException('Expense credit reversal link');
        return InvoiceExpenseCreditPolicy::lines((int)$a->tax_minor,(int)$a->freight_minor,(int)$a->amount_minor,$r->kind==='expense_reverse');
    }
    public function plan(User $u,array $p,?int $except=null): array
    {
        $reverse=$p['kind']==='supplier_expense_reverse';$store=(int)$u->store_id;
        if(DB::transactionLevel()<1||(int)$p['variant_key']!==0||
            (!$reverse&&(!config('mobile_checkout.invoice_expense_credit_enabled')||!config('mobile_checkout.supplier_payable_enabled'))))
            throw new OrderException('Pilot koreksi biaya tidak aktif atau scope tidak valid.',409);
        $id=(int)$p['subject_id'];$amount=(int)$p['amount_minor'];$tax=(int)($p['tax_minor']??0);$freight=(int)($p['freight_minor']??0);
        $original=null;
        if($reverse){
            $original=DB::table('supplier_payable_entries')->where('store_id',$store)->where('id',$id)->where('kind','expense_credit')->lockForUpdate()->first();
            if(!$original||DB::table('supplier_payable_entries')->where('reverses_id',$id)->exists())throw new OrderException('Koreksi asli sudah tidak tersedia.',409);
            $id=(int)$original->invoice_authorization_id;
        }
        [$inv,$entry]=$this->source($store,$id,true);
        if(DB::table('finance_authorizations')->where('store_id',$store)->whereIn('kind',['supplier_expense_credit','supplier_expense_reverse'])
            ->where('supplier_id',$inv->supplier_id)->whereIn('state',['pending','approved'])->when($except!==null,fn($q)=>$q->where('id','!=',$except))
            ->where(fn($q)=>$q->where('document_ref',$p['document_ref'])->orWhere('document_sha256',$p['document_sha256']))->exists())
            throw new OrderException('Dokumen koreksi biaya sudah digunakan.',409);
        try{
            $lines=InvoiceExpenseCreditPolicy::lines($tax,$freight,$amount,$reverse);
            $rows=DB::table('supplier_payable_entries')->where('store_id',$store)->where('invoice_authorization_id',$id)
                ->whereIn('kind',['expense_credit','expense_reverse'])->orderBy('id')->limit(1001)->lockForUpdate()->get();
            $events=[];
            foreach($rows as $r){
                app(ProcurementAccounts::class)->verifiedLines($r);$a=$this->auth($r);
                $events[]=['id'=>(int)$r->id,'kind'=>$r->kind,'tax_minor'=>(int)$a->tax_minor,'freight_minor'=>(int)$a->freight_minor,
                    'reverses_id'=>$r->reverses_id===null?null:(int)$r->reverses_id];
            }
            $remaining=InvoiceExpenseCreditPolicy::remaining((int)$inv->tax_minor,(int)$inv->freight_minor,$events);
            if($reverse){
                $oa=$this->auth($original);if((int)$oa->tax_minor!==$tax||(int)$oa->freight_minor!==$freight||(int)$original->amount_minor!==$amount)
                    throw new \InvalidArgumentException('Original amount mismatch');
                app(ProcurementAccounts::class)->balance($u,$entry);
            }else{
                if($tax>$remaining['tax_minor']||$freight>$remaining['freight_minor'])throw new \InvalidArgumentException('Expense cap');
                app(ProcurementAccounts::class)->invoiceForPayment($u,$id,$amount);
            }
            return ['supplier_id'=>(int)$inv->supplier_id,'invoice_id'=>$id,'receipt_batch_id'=>(int)$entry->receipt_batch_id,
                'kind'=>$reverse?'expense_reverse':'expense_credit','lines'=>$lines,'reverses_id'=>$original?->id];
        }catch(\InvalidArgumentException|\JsonException){throw new OrderException('Koreksi pajak/freight melampaui bukti asli.',409);}
    }
}
