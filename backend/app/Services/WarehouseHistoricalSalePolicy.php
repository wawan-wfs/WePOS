<?php
namespace App\Services;

/** Attested per-mutation location evidence, from a zero aggregate and location origin. */
final class WarehouseHistoricalSalePolicy
{
    public static function replay(array $source,array $mapping,array $physical,int $stock): array
    {
        if(!$source||count($source)>500||count($source)!==count($mapping)||$stock<1||$stock>2147483647)
            throw new \InvalidArgumentException('History bounds');
        $map=[];$balance=[];$sale=[];$refunded=[];$aggregate=0;$last=0;
        foreach($mapping as $m){
            $id=$m['ledger_id']??null;$loc=$m['warehouse_id']??null;$hash=$m['document_sha256']??null;
            if(!is_int($id)||$id<1||isset($map[$id])||!is_int($loc)||$loc<1||!is_string($hash)||!preg_match('/\A[a-f0-9]{64}\z/',$hash))
                throw new \InvalidArgumentException('Location document required');
            $map[$id]=$m;
        }
        foreach($source as $r){
            $id=$r['id'];$delta=$r['delta'];$kind=$r['type'];$order=$r['order_id'];
            if(!is_int($id)||$id<=$last||!isset($map[$id])||!is_int($delta)||!$delta||$r['before']!==$aggregate||
                $r['after']!==$aggregate+$delta||$r['after']<0||$r['after']>2147483647)
                throw new \InvalidArgumentException('Aggregate chain');
            $loc=$map[$id]['warehouse_id'];
            if($kind==='sale'){
                if(!is_int($order)||$order<1||isset($sale[$order])||$delta>=0)throw new \InvalidArgumentException('Sale evidence');
                $sale[$order]=[$loc,-$delta];
            }elseif($kind==='refund'){
                if(!is_int($order)||isset($refunded[$order])||($sale[$order]??null)!==[$loc,$delta]||$delta<=0)
                    throw new \InvalidArgumentException('Original sale location/quantity');
                $refunded[$order]=true;
            }elseif(!in_array($kind,['in','out','adjustment','opname'],true)||$order!==null)throw new \InvalidArgumentException('Unsupported history');
            if(($kind==='in'&&$delta<0)||($kind==='out'&&$delta>0))throw new \InvalidArgumentException('Direction');
            $next=($balance[$loc]??0)+$delta;if($next<0||$next>2147483647)throw new \InvalidArgumentException('Location chain');
            $balance[$loc]=$next;$aggregate=$r['after'];$last=$id;
        }
        $balance=array_filter($balance,fn($n)=>$n!==0);ksort($balance,SORT_NUMERIC);
        $expected=WarehouseOpeningPolicy::allocation($stock,1,$physical);
        if($aggregate!==$stock||$balance!==$expected)throw new \InvalidArgumentException('Physical count differs from history');
        ksort($map,SORT_NUMERIC);
        return ['digest'=>hash('sha256',json_encode([$source,array_values($map),$expected],JSON_THROW_ON_ERROR)),
            'last_ledger_id'=>$last,'sales'=>$sale,'allocation'=>$expected];
    }
}
