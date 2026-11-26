<?php

namespace App\Services;

/** Validate complete locked PO snapshot before performing any write. */
final class PurchaseReceiptPlan
{
    public static function plan(array $current,array $requested): array
    {
        if(!$current||!$requested||count($current)>500||count($requested)>100)
            throw new \InvalidArgumentException('Invalid batch size');
        $lines=[];$remaining=0;
        foreach($current as $row){
            $id=(int)$row['id'];$qty=(int)$row['quantity'];$received=(int)$row['received_quantity'];
            if($id<1||isset($lines[$id])||$qty<1||$qty>StockArithmetic::MAX||$received<0||$received>$qty)
                throw new \InvalidArgumentException('Invalid PO snapshot');
            $lines[$id]=['quantity'=>$qty,'received'=>$received];
            $remaining+=$qty-$received;
        }
        $out=[];$total=0;
        foreach($requested as $row){
            $id=filter_var($row['item_id']??null,FILTER_VALIDATE_INT);
            $qty=filter_var($row['quantity']??null,FILTER_VALIDATE_INT);
            $expected=filter_var($row['expected_received']??null,FILTER_VALIDATE_INT);
            if(!$id||!isset($lines[$id])||isset($out[$id])||$qty===false||$qty<1||
                $expected===false||$expected!==$lines[$id]['received']||$qty>$lines[$id]['quantity']-$expected)
                throw new \InvalidArgumentException('Stale or invalid receipt line');
            $out[$id]=['item_id'=>$id,'quantity'=>$qty,'before'=>$expected,'after'=>$expected+$qty];
            $total+=$qty;
        }
        ksort($out,SORT_NUMERIC);
        return ['lines'=>array_values($out),'received_units'=>$total,'remaining_units'=>$remaining-$total,
            'status'=>$remaining===$total?'received':'partial'];
    }
}
