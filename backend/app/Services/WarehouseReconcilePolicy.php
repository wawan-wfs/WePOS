<?php
namespace App\Services;

/** Replay only recorded movements, never assign a warehouse to absent evidence. */
final class WarehouseReconcilePolicy
{
    public static function replay(array $moves,array $ledger,array $balances,array $expected,int $anchor): array
    {
        if(count($moves)>10000||count($ledger)>10000||count($balances)>5000||$anchor<0)throw new \InvalidArgumentException('History bounds');
        $state=[];$seen=[];$last=0;$opening=[];
        foreach($moves as $m){
            $id=$m['id'];$v=$m['variant_key'];$qty=$m['quantity'];$kind=$m['kind'];$ref=$m['stock_ledger_id'];
            if(!is_int($id)||$id<=$last||!isset($expected[$v])||!is_int($qty)||$qty<1||$qty>2147483647)throw new \InvalidArgumentException('Invalid movement');
            $from=$m['source_id'];$to=$m['destination_id'];
            if($kind==='aggregate'){
                $l=$ledger[$ref]??null;
                if(!$l||$ref<=$anchor||isset($seen[$ref])||$l['variant_key']!==$v||abs($l['quantity'])!==$qty||
                    ($l['quantity']<0?($from===null||$to!==null):($to===null||$from!==null)))throw new \InvalidArgumentException('Aggregate evidence mismatch');
                $seen[$ref]=true;
            }elseif($kind==='opening'){
                if(!$anchor||$ref!==null||$from!==null||$to===null||$seen||$last&&isset($opening['finished']))throw new \InvalidArgumentException('Invalid opening movement');
                $opening[$id]=true;
            }elseif($kind==='transfer'){
                if($ref!==null||$from===null||$to===null||$from===$to)throw new \InvalidArgumentException('Invalid transfer');
                $opening['finished']=true;
            }else throw new \InvalidArgumentException('Unknown movement kind');
            foreach(['source'=>[$from,-$qty],'destination'=>[$to,$qty]] as $side=>[$loc,$delta]){
                if($loc===null){if($m[$side.'_before']!==null||$m[$side.'_after']!==null||$m[$side.'_revision']!==null)throw new \InvalidArgumentException('Unexpected side evidence');continue;}
                if(!is_int($loc)||$loc<1)throw new \InvalidArgumentException('Invalid location');
                $key=$v.':'.$loc;$old=$state[$key]??['quantity'=>0,'revision'=>0];$next=$old['quantity']+$delta;
                if($next<0||$next>2147483647||$m[$side.'_before']!==$old['quantity']||$m[$side.'_after']!==$next||$m[$side.'_revision']!==$old['revision']+1)throw new \InvalidArgumentException('Location chain mismatch');
                $state[$key]=['quantity'=>$next,'revision'=>$old['revision']+1];
            }
            $last=$id;
        }
        $missing=[];foreach($ledger as $id=>$l)if($id>$anchor&&!isset($seen[$id]))$missing[]=$id;
        if($missing)throw new \InvalidArgumentException('Missing location evidence');
        $actual=[];foreach($balances as $b){$key=$b['variant_key'].':'.$b['warehouse_id'];if(isset($actual[$key])||!isset($expected[$b['variant_key']])||$b['quantity']<0||$b['revision']<0)throw new \InvalidArgumentException('Invalid persisted balance');$actual[$key]=['quantity'=>$b['quantity'],'revision'=>$b['revision']];}
        foreach($actual as $k=>$b)if(!isset($state[$k])&&$b===['quantity'=>0,'revision'=>0])unset($actual[$k]);
        ksort($actual,SORT_STRING);ksort($state,SORT_STRING);if($actual!==$state)throw new \InvalidArgumentException('Persisted balance mismatch');
        $sum=[];foreach($state as $k=>$b){$v=(int)explode(':',$k)[0];$sum[$v]=($sum[$v]??0)+$b['quantity'];}
        foreach($expected as $v=>$qty)if(($sum[$v]??0)!==$qty)throw new \InvalidArgumentException('Aggregate mismatch');
        return ['movement_count'=>count($moves),'linked_ledger_count'=>count($seen),'preopening_ledger_count'=>count($ledger)-count($seen),'balances'=>$state];
    }
}
