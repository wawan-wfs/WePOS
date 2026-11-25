<?php

namespace App\Services;

final class StockArithmetic
{
    public const MAX=2147483647;

    public static function move(int $aggregate,int $balance,int $delta,int $revision): array
    {
        if($aggregate<0||$aggregate>self::MAX||$balance<0||$balance>$aggregate||
            $revision<0||$revision===PHP_INT_MAX||$delta===0||$delta < -self::MAX||$delta>self::MAX)
            throw new \InvalidArgumentException('Invalid stock state');
        $next=$aggregate+$delta;$variant=$balance+$delta;
        if($next<0||$next>self::MAX||$variant<0||$variant>$next)
            throw new \InvalidArgumentException('Stock outside limits');
        return ['aggregate'=>$next,'balance'=>$variant,'revision'=>$revision+1];
    }

    public static function grouped(array $lines): array
    {
        $out=[];
        foreach($lines as $line){
            $id=(int)$line['product_id'];$variant=(int)($line['variant_id']??0);$qty=(int)$line['quantity'];
            if($id<1||$variant<0||$qty<1||$qty>self::MAX)throw new \InvalidArgumentException('Invalid stock line');
            $out[$id][$variant]=($out[$id][$variant]??0)+$qty;
            if($out[$id][$variant]>self::MAX)throw new \InvalidArgumentException('Quantity overflow');
        }
        ksort($out,SORT_NUMERIC);
        foreach($out as &$variants)ksort($variants,SORT_NUMERIC);
        return $out;
    }
}
