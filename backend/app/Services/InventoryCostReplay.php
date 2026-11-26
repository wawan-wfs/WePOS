<?php
namespace App\Services;

/** Deterministic valuation from a complete zero-origin stock chain. All money is integer minor units. */
final class InventoryCostReplay
{
    public const MAX=999999999999999;
    public const MAX_QTY=2147483647;

    public static function replay(string $method,array $rows): array
    {
        if(!in_array($method,['fifo','weighted_average'],true)||count($rows)>10000)throw new \InvalidArgumentException('Unsupported method or history limit');
        $stock=0;$value=0;$last=0;$lots=[];$receipts=[];$sales=[];$events=[];
        foreach($rows as $r){
            $id=$r['id']??null;$delta=$r['delta']??null;$after=$r['after']??null;$before=$r['before']??null;$kind=$r['kind']??null;
            if(!is_int($id)||$id<=$last||!is_int($delta)||$delta===0||abs($delta)>self::MAX_QTY||$before!==$stock||!is_int($after)||$after!==$stock+$delta||$after<0||$after>self::MAX_QTY)throw new \InvalidArgumentException('Broken inventory chain');
            $qty=abs($delta);$cost=0;$alloc=[];
            if($kind==='receipt'&&$delta>0){
                $unit=$r['unit_minor']??null;
                if(!is_int($unit)||$unit<0||$unit>intdiv(self::MAX,$qty))throw new \InvalidArgumentException('Missing or invalid acquisition cost');
                $cost=$unit*$qty;$receipts[$id]=['unit'=>$unit,'qty'=>$qty,'returned'=>0];
                if($method==='fifo')$lots[$id]=['qty'=>$qty,'unit'=>$unit];
            }elseif($kind==='sale'&&$delta<0){
                if($method==='fifo'){
                    $remaining=$qty;ksort($lots,SORT_NUMERIC);
                    foreach($lots as $lotId=>&$lot){
                        if($remaining===0)break;
                        $take=min($remaining,$lot['qty']);if(!$take)continue;
                        $alloc[]=['receipt_id'=>$lotId,'quantity'=>$take,'unit_minor'=>$lot['unit']];
                        $cost+=$take*$lot['unit'];$lot['qty']-=$take;$remaining-=$take;
                    }unset($lot);
                    if($remaining)throw new \InvalidArgumentException('Missing FIFO layers');
                }else{$cost=self::averageOut($value,$stock,$qty);}
                $sales[$id]=['quantity'=>$qty,'cost'=>$cost,'allocations'=>$alloc,'reversed'=>false];
            }elseif($kind==='refund'&&$delta>0){
                $source=$r['source_id']??null;$sale=$sales[$source]??null;
                if(!$sale||$sale['reversed']||$sale['quantity']!==$qty)throw new \InvalidArgumentException('Refund lacks original sale');
                $cost=$sale['cost'];$alloc=$sale['allocations'];$sales[$source]['reversed']=true;
                if($method==='fifo')foreach($alloc as $a){$lots[$a['receipt_id']]['qty']+=$a['quantity'];}
            }elseif($kind==='supplier_return'&&$delta<0){
                $source=$r['source_id']??null;$receipt=$receipts[$source]??null;
                if(!$receipt||$qty>$receipt['qty']-$receipt['returned'])throw new \InvalidArgumentException('Return lacks receipt capacity');
                if($method==='fifo'){
                    if($lots[$source]['qty']<$qty)throw new \InvalidArgumentException('Returned FIFO layer no longer available');
                    $cost=$qty*$receipt['unit'];$lots[$source]['qty']-=$qty;
                    $alloc[]=['receipt_id'=>$source,'quantity'=>$qty,'unit_minor'=>$receipt['unit']];
                }else{$cost=self::averageOut($value,$stock,$qty);}
                $receipts[$source]['returned']+=$qty;
            }else{throw new \InvalidArgumentException('Unsupported or unproven stock movement');}
            if($delta>0){if($cost>self::MAX-$value)throw new \InvalidArgumentException('Inventory overflow');$value+=$cost;}
            else{if($cost>$value)throw new \InvalidArgumentException('Inventory underflow');$value-=$cost;}
            $stock=$after;$last=$id;
            if($stock===0&&$value!==0)throw new \InvalidArgumentException('Residual value at zero stock');
            $events[$id]=['kind'=>$kind,'quantity'=>$qty,'cost_minor'=>$cost,'stock_after'=>$stock,'value_after'=>$value,'allocations'=>$alloc];
        }
        return ['method'=>$method,'stock'=>$stock,'value_minor'=>$value,'events'=>$events,'digest'=>hash('sha256',json_encode([$method,$rows],JSON_THROW_ON_ERROR))];
    }

    private static function averageOut(int $value,int $stock,int $qty): int
    {
        if($stock<1||$qty<1||$qty>$stock)throw new \InvalidArgumentException('Invalid weighted quantity');
        if($qty===$stock)return $value;
        // Avoid multiplying the full monetary amount by quantity. Both remainder and quantity are <= 2^31-1.
        $product=($value%$stock)*$qty;
        return intdiv($value,$stock)*$qty+intdiv($product,$stock)+(($product%$stock)*2>=$stock?1:0);
    }
}
