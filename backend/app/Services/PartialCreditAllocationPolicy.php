<?php
namespace App\Services;

/** Exact return quantity and acquisition value allocation to explicit invoice lines. */
final class PartialCreditAllocationPolicy
{
    public static function allocate(array $returns,array $invoices,array $used,array $rows,int $total): array
    {
        if(!$returns||!$invoices||!array_is_list($rows)||!$rows||count($rows)>200||$total<1||$total>FinanceControlPolicy::MAX)throw new \InvalidArgumentException('Allocation bounds');
        $seen=[];$byReturn=[];$byInvoice=[];$result=[];$sum=0;
        foreach($rows as $r){
            $invoice=$r['invoice_id']??null;$rid=$r['return_ledger_id']??null;$q=$r['quantity']??null;
            if(!is_int($invoice)||!is_int($rid)||!is_int($q)||$q<1||!isset($returns[$rid],$invoices[$invoice])||isset($seen[$invoice][$rid]))throw new \InvalidArgumentException('Invalid allocation');
            $source=$returns[$rid];$ledger=$source['receipt_ledger_id'];$line=$invoices[$invoice][$ledger]??null;
            $prior=$used[$invoice][$ledger]??0;$allocated=$byInvoice[$invoice][$ledger]??0;$returned=$byReturn[$rid]??0;
            if(!$line||$line['unit_minor']!==$source['unit_minor']||!is_int($prior)||$prior<0||$prior>$line['quantity']||$q>$line['quantity']-$prior-$allocated||$q>$source['quantity']-$returned||$source['unit_minor']<1||$source['unit_minor']>intdiv(FinanceControlPolicy::MAX,$q))throw new \InvalidArgumentException('Return or invoice capacity mismatch');
            $amount=$q*$source['unit_minor'];if($amount>FinanceControlPolicy::MAX-$sum)throw new \InvalidArgumentException('Amount overflow');
            $sum+=$amount;$seen[$invoice][$rid]=true;$byInvoice[$invoice][$ledger]=$allocated+$q;$byReturn[$rid]=$returned+$q;
            $result[$invoice][]=['invoice_id'=>$invoice,'return_ledger_id'=>$rid,'receipt_ledger_id'=>$ledger,'quantity'=>$q,'amount_minor'=>$amount];
        }
        foreach($returns as $rid=>$r)if(($byReturn[$rid]??0)!==$r['quantity'])throw new \InvalidArgumentException('All return quantities required');
        if($sum!==$total)throw new \InvalidArgumentException('Credit must match goods value');
        ksort($result,SORT_NUMERIC);foreach($result as &$lines)usort($lines,fn($a,$b)=>$a['return_ledger_id']<=>$b['return_ledger_id']);unset($lines);
        return $result;
    }
}
