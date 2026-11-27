<?php
namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Store-serialized receipt capacity reservation for submitted partial invoices. */
final class PartialInvoices
{
    public function plan(User $u,array $p,?int $except=null): array
    {
        if(DB::transactionLevel()<1||(int)$p['variant_key']!==0||
            !config('mobile_checkout.supplier_payable_enabled')||!config('mobile_checkout.partial_invoice_enabled'))
            throw new OrderException('Pilot invoice parsial nonaktif atau scope tidak valid.',409);
        $receipt=app(ReceiptEvidence::class)->batch((int)$u->store_id,(int)$p['subject_id']);
        $rows=DB::table('finance_authorizations')->where('store_id',$u->store_id)->whereIn('kind',['supplier_invoice','supplier_invoice_partial'])
            ->whereIn('state',['pending','approved'])->when($except!==null,fn($q)=>$q->where('id','!=',$except))
            ->where(fn($q)=>$q->where('subject_id',$p['subject_id'])->orWhere(fn($x)=>$x->where('supplier_id',$receipt['supplier_id'])->where('document_ref',$p['document_ref'])))
            ->orderBy('id')->limit(101)->lockForUpdate()->get();
        if($rows->count()>100)throw new OrderException('Batas histori invoice parsial terlampaui.',409);
        $reserved=[];
        try{
            foreach($rows as $r){
                if($r->document_ref===$p['document_ref']||(int)$r->subject_id!==(int)$p['subject_id']||$r->kind==='supplier_invoice')
                    throw new \InvalidArgumentException('Duplicate invoice or full invoice already used');
                $m=$this->match($receipt,$reserved,(array)$r);
                foreach($m['lines'] as $l)$reserved[$l['ledger_id']]=($reserved[$l['ledger_id']]??0)+$l['quantity'];
            }
            return $this->match($receipt,$reserved,$p)+['supplier_id'=>$receipt['supplier_id']];
        }catch(\InvalidArgumentException|\JsonException){throw new OrderException('Invoice parsial melebihi kuantitas receipt, berbeda harga, duplikat atau total tidak cocok.',409);}
    }
    private function match(array $receipt,array $reserved,array $p): array
    {
        return PartialInvoicePolicy::match($receipt['lines'],$reserved,json_decode($p['invoice_lines']??'[]',true,512,JSON_THROW_ON_ERROR),
            (int)($p['tax_minor']??0),(int)($p['freight_minor']??0),(int)$p['amount_minor']);
    }
    public function verifiedPosting(object $entry): array
    {
        $a=DB::table('finance_authorizations')->where('store_id',$entry->store_id)->where('id',$entry->authorization_id)->where('kind','supplier_invoice_partial')->where('state','approved')->first();
        if(!$a||(int)$a->subject_id!==(int)$entry->receipt_batch_id||(int)$a->supplier_id!==(int)$entry->supplier_id||(int)$a->amount_minor!==(int)$entry->amount_minor)
            throw new OrderException('Otorisasi invoice parsial tidak cocok.',409);
        $receipt=app(ReceiptEvidence::class)->batch((int)$entry->store_id,(int)$entry->receipt_batch_id);
        try{$m=$this->match($receipt,[],(array)$a);return PartialInvoicePolicy::posting($m['goods_minor'],$m['tax_minor'],$m['freight_minor'],$m['total_minor']);}
        catch(\InvalidArgumentException|\JsonException){throw new OrderException('Bukti posting invoice parsial tidak valid.',409);}
    }
}
