<?php
namespace App\Services;

/** Original source proof is supplied by the service; this policy conserves each variant/location. */
final class WarehouseHistoricalTransactionPolicy
{
    public static function replay(array $source,array $mapping,array $physical,int $stock,bool $variantMode): array
    {
        if(!$source||count($source)>500||count($source)!==count($mapping)||$stock<1||$stock>2147483647||!array_is_list($mapping)||!array_is_list($physical)||count($physical)>100)
            throw new \InvalidArgumentException('History bounds');
        $map=[];$balance=[];$aggregate=0;$last=0;$variants=[];$sales=[];$refunded=[];$receipts=[];$returns=[];
        foreach($mapping as $m){
            $id=$m['ledger_id']??null;$w=$m['warehouse_id']??null;$hash=$m['document_sha256']??null;
            if(!is_int($id)||$id<1||isset($map[$id])||!is_int($w)||$w<1||!is_string($hash)||!preg_match('/\A[a-f0-9]{64}\z/',$hash))
                throw new \InvalidArgumentException('Location evidence');
            $map[$id]=['ledger_id'=>$id,'warehouse_id'=>$w,'document_sha256'=>$hash];
        }
        foreach($source as $r){
            $id=$r['id'];$v=$r['variant'];$d=$r['delta'];$kind=$r['kind'];$ref=$r['reference_id'];$orig=$r['original_ledger_id'];
            if(!is_int($id)||$id<=$last||!isset($map[$id])||!is_int($d)||!$d||!is_int($v)||($variantMode?$v<1:$v!==0)||
                $r['before']!==$aggregate||$r['after']!==$aggregate+$d||$r['after']<0||$r['after']>2147483647)
                throw new \InvalidArgumentException('Aggregate chain');
            $old=$variants[$v]??['quantity'=>0,'revision'=>0];$qty=$old['quantity']+$d;
            if($qty<0||$qty>$r['after']||($variantMode&&($r['variant_before']!==$old['quantity']||$r['variant_after']!==$qty||$r['revision']!==$old['revision']+1)))
                throw new \InvalidArgumentException('Variant chain');
            $variants[$v]=['quantity'=>$qty,'revision'=>$variantMode?$r['revision']:0];
            $w=$map[$id]['warehouse_id'];
            if($r['known_warehouse_id']!==null&&$r['known_warehouse_id']!==$w)throw new \InvalidArgumentException('Original source location mismatch');
            $key=$v.':'.$ref;
            if($kind==='sale'){
                if($d>=0||!is_int($ref)||$ref<1||isset($sales[$key]))throw new \InvalidArgumentException('Sale source');
                $sales[$key]=[$w,-$d];
            }elseif($kind==='refund'){
                if($d<=0||isset($refunded[$key])||($sales[$key]??null)!==[$w,$d])throw new \InvalidArgumentException('Original sale');
                $refunded[$key]=true;
            }elseif($kind==='receipt'){
                if($d<=0||!is_int($ref)||$ref<1)throw new \InvalidArgumentException('Receipt source');
                $receipts[$id]=['variant'=>$v,'warehouse_id'=>$w,'quantity'=>$d];
            }elseif($kind==='supplier_return'){
                $receipt=$receipts[$orig]??null;
                if($d>=0||!$receipt||$receipt['variant']!==$v||$receipt['warehouse_id']!==$w||-$d>$receipt['quantity']-($returns[$orig]??0))
                    throw new \InvalidArgumentException('Original receipt capacity or location');
                $returns[$orig]=($returns[$orig]??0)-$d;
            }elseif(!in_array($kind,['in','out','adjustment','opname'],true)||$ref!==null||($kind==='in'&&$d<0)||($kind==='out'&&$d>0))
                throw new \InvalidArgumentException('Unsupported source');
            $next=($balance[$v][$w]??0)+$d;if($next<0||$next>2147483647)throw new \InvalidArgumentException('Location chain');
            $balance[$v][$w]=$next;$aggregate=$r['after'];$last=$id;
        }
        if(count($variants)>50||$aggregate!==$stock)throw new \InvalidArgumentException('Variant count or aggregate');
        foreach($balance as $v=>&$cells){$cells=array_filter($cells,fn($q)=>$q!==0);ksort($cells,SORT_NUMERIC);if(!$cells)unset($balance[$v]);}unset($cells);
        ksort($balance,SORT_NUMERIC);ksort($variants,SORT_NUMERIC);
        $expected=[];foreach($variants as $v=>$s)$expected[$v]=$s['quantity'];
        if($variantMode)$actual=WarehouseVariantOpeningPolicy::allocation($expected,$physical);
        else{
            foreach($physical as $p)if(isset($p['variant_id'])&&(int)$p['variant_id']!==0)throw new \InvalidArgumentException('Product variant');
            $actual=[0=>WarehouseOpeningPolicy::allocation($stock,1,$physical)];
        }
        if($actual!==$balance)throw new \InvalidArgumentException('Physical count mismatch');
        ksort($map,SORT_NUMERIC);
        return ['digest'=>hash('sha256',json_encode(['warehouse-history-v2',$source,array_values($map),$actual],JSON_THROW_ON_ERROR)),
            'last_ledger_id'=>$last,'sales'=>$sales,'receipts'=>$receipts,'allocation'=>$actual,'variants'=>$variants,'expected'=>$expected];
    }
}
