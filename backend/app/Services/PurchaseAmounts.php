<?php

namespace App\Services;

final class PurchaseAmounts
{
    // Decimal(15,2), exact minor units. No floating point accumulation.
    public const MAX_TOTAL=999999999999999;

    public static function minor(mixed $value): int
    {
        if(!is_int($value)&&!is_float($value)&&!is_string($value))throw new \InvalidArgumentException('Invalid price');
        $s=(string)$value;
        if(!preg_match('/\A([0-9]{1,9})(?:\.([0-9]{1,2}))?\z/',$s,$m))throw new \InvalidArgumentException('Invalid price');
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }

    public static function decimal(int $minor): string
    {
        if($minor<0||$minor>self::MAX_TOTAL)throw new \InvalidArgumentException('Total outside bounds');
        return intdiv($minor,100).'.'.str_pad((string)($minor%100),2,'0',STR_PAD_LEFT);
    }

    public static function lines(array $input): array
    {
        if(!$input||count($input)>100)throw new \InvalidArgumentException('Invalid line count');
        $seen=[];$rows=[];$total=0;
        foreach($input as $row){
            $p=filter_var($row['product_id']??null,FILTER_VALIDATE_INT);
            $v=filter_var($row['variant_id']??0,FILTER_VALIDATE_INT);
            $q=filter_var($row['quantity']??null,FILTER_VALIDATE_INT);
            if(!$p||$p<1||$v===false||$v<0||!$q||$q<1||$q>1000000)throw new \InvalidArgumentException('Invalid line');
            $key=$p.':'.$v;
            if(isset($seen[$key]))throw new \InvalidArgumentException('Duplicate product variant');
            $seen[$key]=true;
            $unit=self::minor($row['unit_price']??null);
            if($unit>intdiv(self::MAX_TOTAL,$q))throw new \InvalidArgumentException('Line overflow');
            $subtotal=$unit*$q;
            if($subtotal>self::MAX_TOTAL-$total)throw new \InvalidArgumentException('Total overflow');
            $total+=$subtotal;
            $rows[]=['product_id'=>$p,'variant_id'=>$v?:null,'quantity'=>$q,
                'unit_price'=>self::decimal($unit),'subtotal'=>self::decimal($subtotal)];
        }
        usort($rows,fn($a,$b)=>[$a['product_id'],$a['variant_id']??0]<=>[$b['product_id'],$b['variant_id']??0]);
        return ['items'=>$rows,'total'=>self::decimal($total)];
    }
}
