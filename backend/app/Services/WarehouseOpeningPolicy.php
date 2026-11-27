<?php
namespace App\Services;

final class WarehouseOpeningPolicy
{
    public static function history(array $rows,int $stock): string
    {
        if(!$rows||count($rows)>10000||$stock<1||$stock>2147483647)throw new \InvalidArgumentException('Invalid opening history');
        $balance=0;$last=0;
        foreach($rows as $r){
            if(!is_int($r['id'])||$r['id']<=$last||$r['before']!==$balance||!is_int($r['delta'])||!is_int($r['after'])||
                !in_array($r['type'],['in','out','adjustment','opname'],true)||$r['reference']!==null||
                $r['variant']!==null||$r['after']<0||$r['after']>2147483647||$balance+$r['delta']!==$r['after'])
                throw new \InvalidArgumentException('Unproven historical balance');
            $last=$r['id'];$balance=$r['after'];
        }
        if($balance!==$stock)throw new \InvalidArgumentException('Historical balance differs');
        return hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR));
    }

    public static function allocation(int $stock,int $default,array $rows): array
    {
        if($stock<1||$stock>2147483647||$default<1||!$rows||count($rows)>100)throw new \InvalidArgumentException('Invalid allocation');
        $out=[];$sum=0;
        foreach($rows as $r){
            $id=$r['warehouse_id'];$qty=$r['quantity'];
            if(!is_int($id)||!is_int($qty)||$id<1||$qty<1||isset($out[$id])||$qty>$stock-$sum)throw new \InvalidArgumentException('Invalid physical count');
            $out[$id]=$qty;$sum+=$qty;
        }
        if($sum!==$stock)throw new \InvalidArgumentException('Allocation must conserve aggregate');
        ksort($out,SORT_NUMERIC);return $out;
    }
}
