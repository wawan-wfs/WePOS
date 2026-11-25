<?php
namespace App\Services;

final class VariantOpeningPlan
{
    public static function validate(int $balance,array $activeIds,array $rows): array
    {
        if($balance<=0||$balance>StockArithmetic::MAX||!$activeIds||count($activeIds)>500||count($rows)!==count($activeIds))
            throw new \InvalidArgumentException('Invalid allocation size');
        $allowed=array_fill_keys($activeIds,true);$out=[];$sum=0;
        foreach($rows as $row){
            $id=filter_var($row['variant_id']??null,FILTER_VALIDATE_INT);
            $qty=filter_var($row['quantity']??null,FILTER_VALIDATE_INT);
            if(!$id||!isset($allowed[$id])||isset($out[$id])||$qty===false||$qty<0||$qty>$balance-$sum)
                throw new \InvalidArgumentException('Invalid allocation line');
            $out[$id]=$qty;$sum+=$qty;
        }
        if($sum!==$balance)throw new \InvalidArgumentException('Allocation does not reconcile');
        ksort($out,SORT_NUMERIC);return $out;
    }

    public static function ledgerHash(array $rows,int $balance): string
    {
        $previous=0;$last=0;$digest=hash_init('sha256');
        foreach($rows as $row){
            $id=(int)$row['id'];$before=(int)$row['quantity_before'];$delta=(int)$row['quantity'];$after=(int)$row['quantity_after'];
            if($id<=$last||$before!==$previous||$before+$delta!==$after||$after<0||$after>StockArithmetic::MAX||
                !empty($row['variant_id'])||!in_array($row['type'],['in','out','adjustment','opname','transfer'],true))
                throw new \InvalidArgumentException('Source ledger is not reconciled');
            hash_update($digest,json_encode([$id,$before,$delta,$after,$row['type']],JSON_THROW_ON_ERROR)."\n");
            $previous=$after;$last=$id;
        }
        if(!$last||$previous!==$balance)throw new \InvalidArgumentException('Source ledger balance mismatch');
        return hash_final($digest);
    }
}
