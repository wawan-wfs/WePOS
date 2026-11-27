<?php
namespace App\Services;

use App\Models\{User,StockLedger};
use Illuminate\Support\Facades\DB;

/** Reconstruct mappings from immutable approval, return and receipt evidence. */
final class PartialCreditAllocations
{
    public function mapping(int $store,array $a): array
    {
        $ret=DB::table('supplier_return_batches')->where('store_id',$store)->where('id',$a['subject_id'])->where('state','approved')->first();
        if(!$ret)throw new OrderException('Retur asli tidak ditemukan.',409);
        $receipt=app(ReceiptEvidence::class)->batch($store,(int)$ret->receipt_batch_id);
        try{
            $e=json_decode($ret->evidence,true,512,JSON_THROW_ON_ERROR);
            $rows=json_decode($a['credit_allocations']??'[]',true,512,JSON_THROW_ON_ERROR);
            if(!is_array($rows)||count($rows)>200||!is_array($e['lines']??null)||count($e['lines'])>100)throw new \InvalidArgumentException('Bounds');
            $returns=[];$invoices=[];
            foreach($e['lines'] as $l){
                $rid=(int)$l['return_ledger_id'];$sid=(int)$l['receipt_ledger_id'];$src=$receipt['lines'][$sid]??null;
                $move=StockLedger::where('store_id',$store)->whereKey($rid)->first();
                $q=(int)$l['quantity'];$unit=AccountingPolicy::minor($l['unit_cost']);
                if(isset($returns[$rid])||!$src||!$move||$move->reference_type!=='supplier_return_batch'||(int)$move->reference_id!==(int)$ret->id||
                    $move->type!=='out'||(int)$move->quantity!==-$q||(int)$move->product_id!==$src['product_id']||(int)$move->variant_id!==$src['variant_key']||
                    $src['unit_minor']!==$unit||AccountingPolicy::minor($move->unit_cost)!==$unit)throw new \InvalidArgumentException('Return evidence');
                $returns[$rid]=['receipt_ledger_id'=>$sid,'quantity'=>$q,'unit_minor'=>$unit];
            }
            foreach($rows as $l){
                $id=$l['invoice_id'];if(isset($invoices[$id]))continue;
                $inv=DB::table('finance_authorizations')->where('store_id',$store)->where('id',$id)->where('kind','supplier_invoice_partial')->where('state','approved')->first();
                $entry=DB::table('supplier_payable_entries')->where('store_id',$store)->where('authorization_id',$id)->where('kind','invoice')->first();
                if(!$inv||!$entry||(int)$inv->subject_id!==$receipt['batch_id']||(int)$entry->receipt_batch_id!==$receipt['batch_id']||
                    (int)$inv->supplier_id!==$receipt['supplier_id']||(int)$entry->supplier_id!==$receipt['supplier_id']||(int)$entry->amount_minor!==(int)$inv->amount_minor)throw new \InvalidArgumentException('Invoice scope');
                FinanceAuthorizations::assertFingerprint($inv);
                $m=PartialInvoicePolicy::match($receipt['lines'],[],json_decode($inv->invoice_lines,true,512,JSON_THROW_ON_ERROR),(int)$inv->tax_minor,(int)$inv->freight_minor,(int)$inv->amount_minor);
                $invoices[$id]=array_column($m['lines'],null,'ledger_id');
            }
            return PartialCreditAllocationPolicy::allocate($returns,$invoices,[],$rows,(int)$a['amount_minor']);
        }catch(\InvalidArgumentException|\JsonException){throw new OrderException('Alokasi kredit tidak cocok dengan bukti retur/invoice.',409);}
    }

    public function plan(User $u,array $a,?int $except=null): array
    {
        if(DB::transactionLevel()<1||!config('mobile_checkout.partial_credit_enabled')||!config('mobile_checkout.supplier_payable_enabled'))
            throw new OrderException('Pilot alokasi kredit nonaktif.',409);
        $mapping=$this->mapping((int)$u->store_id,$a);$ids=array_keys($mapping);
        $prior=DB::table('supplier_payable_entries as c')->where('c.store_id',$u->store_id)->where('c.kind','credit_apply')
            ->whereIn('c.invoice_authorization_id',$ids)->when($except!==null,fn($q)=>$q->where('c.authorization_id','!=',$except))
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('supplier_payable_entries as r')->whereColumn('r.reverses_id','c.id'))
            ->orderBy('c.id')->limit(1001)->get();
        if($prior->count()>1000)throw new OrderException('Batas histori kredit terlampaui.',409);
        $used=[];
        foreach($prior as $p){
            $auth=DB::table('finance_authorizations')->where('store_id',$u->store_id)->where('id',$p->authorization_id)->where('kind','supplier_credit')->where('state','approved')->first();
            if(!$auth||!$auth->credit_allocations)throw new OrderException('Kredit lama tidak memiliki alokasi baris.',409);
            $m=$this->mapping((int)$u->store_id,(array)$auth);$id=(int)$p->invoice_authorization_id;$lines=$m[$id]??[];
            if(array_sum(array_column($lines,'amount_minor'))!==(int)$p->amount_minor)throw new OrderException('Nilai kredit sebelumnya tidak cocok.',409);
            foreach($lines as $l){$sid=$l['receipt_ledger_id'];$used[$id][$sid]=($used[$id][$sid]??0)+$l['quantity'];}
        }
        foreach($mapping as $id=>$lines){
            $inv=DB::table('finance_authorizations')->where('store_id',$u->store_id)->where('id',$id)->first();
            $capacity=array_column(json_decode($inv->invoice_lines,true,512,JSON_THROW_ON_ERROR),'quantity','ledger_id');
            foreach($lines as $l){
                $sid=$l['receipt_ledger_id'];$used[$id][$sid]=($used[$id][$sid]??0)+$l['quantity'];
                if($used[$id][$sid]>($capacity[$sid]??0))throw new OrderException('Kredit melebihi kapasitas baris invoice.',409);
            }
            app(ProcurementAccounts::class)->invoiceForPayment($u,$id,array_sum(array_column($lines,'amount_minor')));
        }
        return $mapping;
    }
}
