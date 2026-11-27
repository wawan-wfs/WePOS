<?php
namespace App\Services;

/** Version 1: internal tender ledger, approved standard-cost references, credit document controls. */
final class AccountingPolicy
{
    public const MAX=999999999999999;
    public const ACCOUNTS=['cash','card_clearing','transfer_clearing','qris_clearing','other_clearing','sales_revenue','tax_payable','service_charge_clearing'];

    public static function minor(mixed $value): int
    {
        if(!is_string($value)&&!is_int($value))throw new \InvalidArgumentException('Exact decimal required');
        if(!preg_match('/\A([0-9]{1,13})(?:\.([0-9]{1,2}))?\z/',(string)$value,$m))throw new \InvalidArgumentException('Invalid decimal');
        $n=(int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
        if($n>self::MAX)throw new \InvalidArgumentException('Amount overflow');
        return $n;
    }

    public static function sale(string $total,string $tax,string $service,array $payments): array
    {
        $total=self::minor($total);$tax=self::minor($tax);$service=self::minor($service);
        if($total<1||$tax>$total||$service>$total-$tax||!$payments||count($payments)>100)throw new \InvalidArgumentException('Invalid sale');
        $lines=[];
        foreach($payments as $p){
            $account=match($p['method']??null){'cash'=>'cash','card'=>'card_clearing','transfer'=>'transfer_clearing','qris'=>'qris_clearing','other'=>'other_clearing',default=>throw new \InvalidArgumentException('Unknown tender')};
            $amount=self::minor($p['amount']??null);
            if($amount<1)throw new \InvalidArgumentException('Zero tender');
            $lines[]=['account'=>$account,'debit'=>$amount,'credit'=>0];
        }
        foreach(['sales_revenue'=>$total-$tax-$service,'tax_payable'=>$tax,'service_charge_clearing'=>$service] as $a=>$v){
            if($v>0)$lines[]=['account'=>$a,'debit'=>0,'credit'=>$v];
        }
        return self::balanced($lines);
    }

    public static function balanced(array $lines): array
    {
        if(count($lines)<2||count($lines)>103)throw new \InvalidArgumentException('Invalid journal size');
        $d=0;$c=0;$group=[];
        foreach($lines as $l){
            $a=$l['account']??null;$x=$l['debit']??null;$y=$l['credit']??null;
            if(!in_array($a,self::ACCOUNTS,true)||!is_int($x)||!is_int($y)||$x<0||$y<0||($x===0)==($y===0)||$x>self::MAX-$d||$y>self::MAX-$c)throw new \InvalidArgumentException('Invalid journal line');
            $d+=$x;$c+=$y;$group[$a]??=['account'=>$a,'debit'=>0,'credit'=>0];$group[$a]['debit']+=$x;$group[$a]['credit']+=$y;
        }
        if($d!==$c||$d===0)throw new \InvalidArgumentException('Unbalanced entry');
        ksort($group,SORT_STRING);return array_values($group);
    }

    public static function reverse(array $lines): array
    {
        return self::balanced(array_map(fn($l)=>['account'=>$l['account'],'debit'=>$l['credit'],'credit'=>$l['debit']],self::balanced($lines)));
    }

    public static function extendedCost(int $unit,int $qty): int
    {
        if($unit<0||$qty<1||$unit>intdiv(self::MAX,$qty))throw new \InvalidArgumentException('Invalid cost');
        return $unit*$qty;
    }

    public static function credit(int $maximum,int $amount,string $reference,string $digest): string
    {
        $ref=strtoupper(trim($reference));
        if($maximum<1||$maximum>self::MAX||$amount<1||$amount>$maximum||!preg_match('/\A[A-Z0-9][A-Z0-9 ._\/-]{0,79}\z/',$ref)||!preg_match('/\A[a-f0-9]{64}\z/',$digest))throw new \InvalidArgumentException('Invalid credit evidence');
        return $ref;
    }
}
