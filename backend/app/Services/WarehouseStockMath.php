<?php

namespace App\Services;

final class WarehouseStockMath
{
    public static function change(int $balance,int $delta,int $revision): array
    {
        if($balance<0||$balance>StockArithmetic::MAX||$revision<0||$revision===PHP_INT_MAX||
            !$delta||$delta < -StockArithmetic::MAX||$delta>StockArithmetic::MAX||
            $balance+$delta<0||$balance+$delta>StockArithmetic::MAX)
            throw new \InvalidArgumentException('Invalid location transition');
        return ['quantity'=>$balance+$delta,'revision'=>$revision+1];
    }
    public static function transfer(int $from,int $to,int $quantity,int $fromRevision,int $toRevision): array
    {
        if($quantity<=0||$from<0||$to<0||$from+$to>StockArithmetic::MAX)
            throw new \InvalidArgumentException('Invalid transfer');
        return ['source'=>self::change($from,-$quantity,$fromRevision),
            'destination'=>self::change($to,$quantity,$toRevision)];
    }
}
