<?php
namespace App\Services;

/** Exact minor-unit finance controls. No inference of payments or opening amounts. */
final class FinanceControlPolicy
{
    public const MAX=999999999999999;
    public static function matchInvoice(array $receipt,array $submitted,int $total): array
    {
        if(!$receipt||count($receipt)>100||count($submitted)!==count($receipt)||!array_is_list($submitted))throw new \InvalidArgumentException('Complete receipt lines required');
        $out=[];$sum=0;
        foreach($submitted as $l){
            $id=$l['ledger_id']??null;$q=$l['quantity']??null;$u=$l['unit_minor']??null;
            if(!is_int($id)||$id<1||isset($out[$id])||!isset($receipt[$id])||!is_int($q)||$q<1||!is_int($u)||$u<0||$u>intdiv(self::MAX,$q))throw new \InvalidArgumentException('Invalid invoice line');
            $r=$receipt[$id];$v=$q*$u;
            if($q!==$r['quantity']||$u!==$r['unit_minor']||$v!==$r['value_minor']||$v>self::MAX-$sum)throw new \InvalidArgumentException('Invoice line variance');
            $sum+=$v;$out[$id]=['ledger_id'=>$id,'quantity'=>$q,'unit_minor'=>$u];
        }
        if($sum!==$total||$sum<1)throw new \InvalidArgumentException('Invoice total mismatch');
        ksort($out,SORT_NUMERIC);return array_values($out);
    }
    public static function outstanding(int $invoice,array $events): int
    {
        if($invoice<1||$invoice>self::MAX||count($events)>1000)throw new \InvalidArgumentException('Invalid invoice history');
        $balance=$invoice;$principal=$invoice;$active=[];$last=0;
        foreach($events as $e){
            $id=$e['id']??null;$amount=$e['amount_minor']??null;$kind=$e['kind']??null;$original=$e['reverses_id']??null;
            if(!is_int($id)||$id<=$last||!is_int($amount)||$amount<1||$amount>self::MAX)throw new \InvalidArgumentException('Invalid payable event');
            if(in_array($kind,['credit_apply','payment','expense_credit'],true)){
                if($original!==null||$amount>$balance)throw new \InvalidArgumentException('Overapplication');
                $active[$id]=[$kind,$amount];$balance-=$amount;
            }elseif(in_array($kind,['credit_reverse','payment_reverse','expense_reverse'],true)){
                $expected=match($kind){'credit_reverse'=>'credit_apply','payment_reverse'=>'payment','expense_reverse'=>'expense_credit'};
                if(!is_int($original)||($active[$original]??null)!==[$expected,$amount]||$amount>$principal-$balance)throw new \InvalidArgumentException('Invalid original reversal');
                unset($active[$original]);$balance+=$amount;
            }elseif($kind==='expense_debit'){
                if($original!==null||$amount>self::MAX-$principal)throw new \InvalidArgumentException('Debit adjustment overflow');
                $active[$id]=[$kind,$amount];$principal+=$amount;$balance+=$amount;
            }elseif($kind==='expense_debit_reverse'){
                if(!is_int($original)||($active[$original]??null)!==['expense_debit',$amount]||$amount>$balance)
                    throw new \InvalidArgumentException('Debit adjustment already applied or paid');
                unset($active[$original]);$principal-=$amount;$balance-=$amount;
            }else{throw new \InvalidArgumentException('Unknown payable event');}
            $last=$id;
        }
        return $balance;
    }
    public static function pair(string $debit,string $credit,int $amount): array
    {
        if(!in_array($debit,self::ACCOUNTS,true)||!in_array($credit,self::ACCOUNTS,true)||$debit===$credit||$amount<0||$amount>self::MAX)throw new \InvalidArgumentException('Invalid posting');
        if($amount===0)return [];
        $lines=[['account'=>$debit,'debit'=>$amount,'credit'=>0],['account'=>$credit,'debit'=>0,'credit'=>$amount]];
        usort($lines,fn($a,$b)=>strcmp($a['account'],$b['account']));return $lines;
    }
    public const ACCOUNTS=['cash','card_clearing','transfer_clearing','qris_clearing','other_clearing','sales_revenue','tax_payable','service_charge_clearing','goods_received_clearing','supplier_payable','supplier_return_clearing','payment_attestation_clearing','inventory','opening_equity','cost_of_goods_sold','accounts_receivable','receivable_opening_equity','collection_attestation_clearing','bank','fixed_assets','prepaid_expenses','accumulated_depreciation','other_liabilities','capital','retained_earnings','purchase_tax_expense','freight_expense','provider_fee_expense'];
    public static function inventory(string $kind,int $amount): array
    {
        return match($kind){
            'opening'=>self::pair('inventory','opening_equity',$amount),
            'receipt'=>self::pair('inventory','goods_received_clearing',$amount),
            'sale'=>self::pair('cost_of_goods_sold','inventory',$amount),
            'refund'=>self::pair('inventory','cost_of_goods_sold',$amount),
            'supplier_return'=>self::pair('supplier_return_clearing','inventory',$amount),
            default=>throw new \InvalidArgumentException('Unknown inventory event')};
    }
    public static function trial(array $entries): array
    {
        $totals=[];$d=0;$c=0;
        foreach($entries as $lines){
            $ed=0;$ec=0;
            foreach($lines as $l){
                $a=$l['account']??null;$x=$l['debit']??null;$y=$l['credit']??null;
                if(!in_array($a,self::ACCOUNTS,true)||!is_int($x)||!is_int($y)||$x<0||$y<0||($x===0)==($y===0)||$x>self::MAX-$d||$y>self::MAX-$c)throw new \InvalidArgumentException('Invalid trial line');
                $ed+=$x;$ec+=$y;$d+=$x;$c+=$y;
                $totals[$a]??=['account'=>$a,'debit'=>0,'credit'=>0];$totals[$a]['debit']+=$x;$totals[$a]['credit']+=$y;
            }
            if($ed!==$ec)throw new \InvalidArgumentException('Unbalanced source entry');
        }
        ksort($totals,SORT_STRING);return ['accounts'=>array_values($totals),'debit'=>$d,'credit'=>$c];
    }
}
