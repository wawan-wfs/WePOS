<?php

namespace App\Services;

/** Pure receipt-linked quantity and value planner; no settlement or stock writes. */
final class SupplierReturnPlan
{
    public static function plan(array $receipt, array $returned, array $requested): array
    {
        if (!$receipt || count($receipt)>100 || !$requested || count($requested)>100) {
            throw new \InvalidArgumentException('Invalid return batch size');
        }
        $integer=static function(mixed $v,int $min=1): int {
            if ((!is_int($v)&&!is_string($v)) || !preg_match('/\A[0-9]+\z/',(string)$v) ||
                filter_var($v,FILTER_VALIDATE_INT)===false || (int)$v<$min || (int)$v>2147483647) {
                throw new \InvalidArgumentException('Invalid return integer');
            }
            return (int)$v;
        };
        $source=[];$ledgers=[];
        foreach ($receipt as $row) {
            $id=$integer($row['item_id']??null);$ledger=$integer($row['ledger_id']??null);
            $qty=$integer($row['quantity']??null);$product=$integer($row['product_id']??null);
            $variant=isset($row['variant_id'])?$integer($row['variant_id']):null;
            $cost=PurchaseAmounts::minor($row['unit_cost']??null);
            if (isset($source[$id])||isset($ledgers[$ledger])) throw new \InvalidArgumentException('Duplicate receipt evidence');
            $ledgers[$ledger]=true;
            $source[$id]=['item_id'=>$id,'receipt_ledger_id'=>$ledger,'product_id'=>$product,'variant_id'=>$variant,
                'received'=>$qty,'unit_minor'=>$cost];
        }
        foreach ($returned as $id=>$qty) {
            if (!isset($source[$id])||$integer($qty,0)>$source[$id]['received']) throw new \InvalidArgumentException('Invalid return history');
        }
        $out=[];$total=0;
        foreach ($requested as $row) {
            $id=$integer($row['item_id']??null);$qty=$integer($row['quantity']??null);
            $expected=$integer($row['expected_returned']??null,0);
            if (!isset($source[$id])||isset($out[$id])||$expected!==(int)($returned[$id]??0)||
                $qty>$source[$id]['received']-$expected) throw new \InvalidArgumentException('Stale or excess return');
            $s=$source[$id];$cost=$s['unit_minor'];
            if ($cost>intdiv(PurchaseAmounts::MAX_TOTAL-$total,$qty)) throw new \InvalidArgumentException('Return value overflow');
            $total+=$cost*$qty;
            unset($s['unit_minor']);
            $out[$id]=$s+['quantity'=>$qty,'expected_returned'=>$expected,'returned_after'=>$expected+$qty,
                'unit_cost'=>PurchaseAmounts::decimal($cost),'reference_value'=>PurchaseAmounts::decimal($cost*$qty)];
        }
        ksort($out,SORT_NUMERIC);
        return ['lines'=>array_values($out),'reference_value'=>PurchaseAmounts::decimal($total),'settlement_recorded'=>false];
    }
}
