<?php
namespace App\Services;

/** Historical variant opening without inventing order or purchase locations. */
final class WarehouseVariantOpeningPolicy
{
    public static function history(array $rows,array $variants,int $stock): string
    {
        if(!$rows||count($rows)>10000||!$variants||count($variants)>50||$stock<1||$stock>2147483647)throw new \InvalidArgumentException('Invalid history bounds');
        $state=[];$aggregate=0;$last=0;
        foreach($variants as $id=>$v){
            if(!is_int($id)||$id<1||!is_int($v['quantity'])||$v['quantity']<0||$v['quantity']>2147483647||!is_int($v['revision'])||$v['revision']<0)throw new \InvalidArgumentException('Invalid variant state');
            $state[$id]=['quantity'=>0,'revision'=>0];
        }
        foreach($rows as $r){
            $id=$r['id'];$v=$r['variant'];$delta=$r['delta'];
            if(!is_int($id)||$id<=$last||!is_int($v)||!isset($state[$v])||!is_int($delta)||$delta===0||abs($delta)>2147483647||
                !in_array($r['type'],['in','out','opname'],true)||($r['reference']!==null&&!($r['type']==='opname'&&$r['reference']==='variant_opname'))||$r['before']!==$aggregate||
                $r['after']!==$aggregate+$delta||$r['after']<0||$r['after']>2147483647||
                $r['variant_before']!==$state[$v]['quantity']||$r['variant_after']!==$state[$v]['quantity']+$delta||
                $r['variant_after']<0||$r['variant_after']>$r['after']||$r['revision']!==$state[$v]['revision']+1)
                throw new \InvalidArgumentException('Variant chain not proven');
            $state[$v]=['quantity'=>$r['variant_after'],'revision'=>$r['revision']];$aggregate=$r['after'];$last=$id;
        }
        ksort($state,SORT_NUMERIC);ksort($variants,SORT_NUMERIC);
        if($state!==$variants||$aggregate!==$stock)throw new \InvalidArgumentException('Variant balance or revision mismatch');
        return hash('sha256',json_encode(['variant-opening-v1',$rows,$variants],JSON_THROW_ON_ERROR));
    }
    public static function allocation(array $variants,array $rows): array
    {
        if(!$variants||count($variants)>50||!$rows||count($rows)>100||!array_is_list($rows))throw new \InvalidArgumentException('Allocation bounds');
        $out=[];$sum=[];
        foreach($rows as $r){
            $v=$r['variant_id']??null;$w=$r['warehouse_id']??null;$q=$r['quantity']??null;
            if(!is_int($v)||!isset($variants[$v])||!is_int($w)||$w<1||!is_int($q)||$q<1||isset($out[$v][$w])||$q>$variants[$v]-($sum[$v]??0))throw new \InvalidArgumentException('Invalid variant allocation');
            $out[$v][$w]=$q;$sum[$v]=($sum[$v]??0)+$q;
        }
        foreach($variants as $v=>$qty)if(($sum[$v]??0)!==$qty)throw new \InvalidArgumentException('Variant allocation does not conserve stock');
        ksort($out,SORT_NUMERIC);foreach($out as &$locations)ksort($locations,SORT_NUMERIC);unset($locations);return $out;
    }
}
