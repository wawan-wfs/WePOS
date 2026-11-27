<?php
namespace App\Services;

/** Bounded exact values from recorded physical stock movements, never financial postings. */
final class ProcurementReferenceTotals
{
    public static function summarize(array $rows): array
    {
        if(count($rows)>10000)return ['complete'=>false,'limit_exceeded'=>true,'invalid_rows'=>null,'receipt_value'=>null,'return_value'=>null,'receipt_rows'=>null,'return_rows'=>null];
        $amount=['receipt'=>0,'return'=>0];$count=['receipt'=>0,'return'=>0];$invalid=0;
        foreach($rows as $r){
            try{
                $qty=filter_var($r['quantity']??null,FILTER_VALIDATE_INT);
                $receipt=($r['reference_type']??null)==='purchase_receipt_batch'&&($r['type']??null)==='in'&&$qty>0&&!empty($r['receipt_id']);
                $return=($r['reference_type']??null)==='supplier_return_batch'&&($r['type']??null)==='out'&&$qty<0&&!empty($r['return_id'])&&($r['return_state']??null)==='approved';
                if($qty===false||abs($qty)>2147483647||(!$receipt&&!$return)||$r['unit_cost']===null)throw new \InvalidArgumentException('Invalid evidence');
                $kind=$receipt?'receipt':'return';$cost=PurchaseAmounts::minor((string)$r['unit_cost']);$units=abs($qty);
                if($cost>intdiv(PurchaseAmounts::MAX_TOTAL-$amount[$kind],$units))throw new \InvalidArgumentException('Value overflow');
                $amount[$kind]+=$cost*$units;$count[$kind]++;
            }catch(\InvalidArgumentException){$invalid++;}
        }
        return ['complete'=>$invalid===0,'limit_exceeded'=>false,'invalid_rows'=>$invalid,
            'receipt_value'=>PurchaseAmounts::decimal($amount['receipt']),'return_value'=>PurchaseAmounts::decimal($amount['return']),
            'receipt_rows'=>$count['receipt'],'return_rows'=>$count['return']];
    }
}
