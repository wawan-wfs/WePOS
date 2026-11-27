<?php
namespace App\Services;

/** Reconstruct the exact historical request payload, preserving optional field absence. */
final class FinanceRequestFingerprint
{
    public static function hash(array $r): string
    {
        $k=$r['kind'];
        $p=['kind'=>$k,'subject_id'=>(int)$r['subject_id'],'variant_key'=>(int)$r['variant_key'],'document_ref'=>$r['document_ref'],
            'document_sha256'=>$r['document_sha256'],'amount_minor'=>(int)$r['amount_minor'],'reason'=>$r['reason']];
        foreach(['invoice_lines','credit_allocations'] as $field)if(isset($r[$field]))$p[$field]=$r[$field];
        if(in_array($k,['supplier_invoice_partial','supplier_expense_credit','supplier_expense_reverse','supplier_expense_debit','supplier_expense_debit_rev'],true)){
            $p['tax_minor']=(int)$r['tax_minor'];$p['freight_minor']=(int)$r['freight_minor'];
        }
        if($k==='inventory_opening'){$p['valuation_method']=$r['valuation_method'];$p['source_digest']=$r['source_digest'];}
        if($k==='entity_opening')$p['opening_lines']=$r['opening_lines'];
        if(in_array($k,['warehouse_history_open','warehouse_history_v2'],true)){
            $p['warehouse_mapping']=$r['warehouse_mapping'];$p['warehouse_physical']=$r['warehouse_physical'];
            $p['warehouse_default_id']=(int)$r['warehouse_default_id'];$p['source_digest']=$r['source_digest'];
        }
        if($k==='historical_tender')$p['source_digest']=$r['source_digest'];
        if($k==='pos_credit_issue'){$p['source_digest']=$r['source_digest'];$p['due_date']=$r['due_date'];}
        if($k==='receivable_opening'&&isset($r['due_date']))$p['due_date']=$r['due_date'];
        foreach(['credit_shift_id','credit_cash_minor'] as $field)if(isset($r[$field]))$p[$field]=(int)$r[$field];
        if(isset($r['provider_order_ref']))$p['provider_order_ref']=$r['provider_order_ref'];
        if(isset($r['credit_noncash_tenders']))$p['credit_noncash_tenders']=$r['credit_noncash_tenders'];
        if(in_array($k,['provider_payout','provider_payout_rev'],true)){$p['payout_net_minor']=(int)$r['payout_net_minor'];$p['payout_fee_minor']=(int)$r['payout_fee_minor'];}
        return hash('sha256',json_encode($p,JSON_THROW_ON_ERROR));
    }
}
