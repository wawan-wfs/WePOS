<?php
namespace App\Services;

/** Explicit incremental opening and document-matched bank clearing. */
final class EntityLedgerPolicy
{
    public const OPENING_DEBIT=['cash','bank','fixed_assets','prepaid_expenses'];
    public const OPENING_CREDIT=['accumulated_depreciation','other_liabilities','capital','retained_earnings'];
    public static function opening(array $rows,int $amount): array
    {
        if(!array_is_list($rows)||count($rows)<2||count($rows)>8||$amount<1)throw new \InvalidArgumentException('Opening bounds');
        $seen=[];
        foreach($rows as $r){
            $a=$r['account']??null;$d=$r['debit']??null;$c=$r['credit']??null;
            if(!is_string($a)||isset($seen[$a])||!is_int($d)||!is_int($c)||$d<0||$c<0||($d===0)==($c===0)||
                ($d>0&&!in_array($a,self::OPENING_DEBIT,true))||($c>0&&!in_array($a,self::OPENING_CREDIT,true)))throw new \InvalidArgumentException('Invalid opening account or side');
            $seen[$a]=['account'=>$a,'debit'=>$d,'credit'=>$c];
        }
        ksort($seen,SORT_STRING);$lines=array_values($seen);$trial=FinanceControlPolicy::trial([$lines]);
        if($trial['debit']!==$amount)throw new \InvalidArgumentException('Opening total mismatch');
        return $lines;
    }
    public static function bank(string $kind,int $amount,int $sourceAmount): array
    {
        if($amount<1||$amount!==$sourceAmount)throw new \InvalidArgumentException('Exact source amount required');
        return match($kind){
            'ap_bank_match'=>FinanceControlPolicy::pair('payment_attestation_clearing','bank',$amount),
            'ar_bank_match'=>FinanceControlPolicy::pair('bank','collection_attestation_clearing',$amount),
            default=>throw new \InvalidArgumentException('Unknown clearing source')};
    }
    public static function reverse(array $lines): array
    {
        FinanceControlPolicy::trial([$lines]);
        if(count($lines)!==2)throw new \InvalidArgumentException('Only matched bank pair can reverse');
        return array_map(fn($l)=>['account'=>$l['account'],'debit'=>$l['credit'],'credit'=>$l['debit']],$lines);
    }
    public static function aging(string $asOf,?string $due,int $outstanding): string
    {
        if($outstanding<0||$outstanding>FinanceControlPolicy::MAX)throw new \InvalidArgumentException('Invalid balance');
        $date=static function(string $v): \DateTimeImmutable {
            $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$v,new \DateTimeZone('UTC'));
            if(!$d||$d->format('Y-m-d')!==$v)throw new \InvalidArgumentException('Invalid date');return $d;
        };
        $a=$date($asOf);if($due===null)return 'unknown_due';$b=$date($due);
        if($outstanding===0)return 'closed';$days=(int)$b->diff($a)->format('%r%a');
        return match(true){$days<=0=>'current',$days<=30=>'1_30',$days<=60=>'31_60',$days<=90=>'61_90',default=>'over_90'};
    }
}
