<?php
namespace App\Services;

/** Immutable cash movement projection; signed amount is never a payment surrogate. */
final class CreditCashPolicy
{
    public static function movement(string $kind,int $amount,int $deposit,bool $cashCollection): int
    {
        if($amount<1||$amount>FinanceControlPolicy::MAX||$deposit<0||$deposit>FinanceControlPolicy::MAX)
            throw new \InvalidArgumentException('Cash bounds');
        return match($kind){
            'issue'=>$deposit<$amount?$deposit:throw new \InvalidArgumentException('Positive AR required'),
            'collection'=>$cashCollection?$amount:0,
            'collection_reverse'=>$cashCollection?-$amount:0,
            'void'=>-$deposit,
            default=>throw new \InvalidArgumentException('Unknown credit movement')
        };
    }
    public static function decimal(int $minor): string
    {
        if($minor<0||$minor>FinanceControlPolicy::MAX)throw new \InvalidArgumentException('Cash amount');
        return intdiv($minor,100).'.'.str_pad((string)($minor%100),2,'0',STR_PAD_LEFT);
    }
}
