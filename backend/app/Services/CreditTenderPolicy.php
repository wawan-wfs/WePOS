<?php
namespace App\Services;

/** Attested noncash deposits, not provider settlement. One original reference per tender. */
final class CreditTenderPolicy
{
    public const ACCOUNTS=['card'=>'card_clearing','qris'=>'qris_clearing','transfer'=>'transfer_clearing'];
    public static function normalize(array $rows): array
    {
        if(!array_is_list($rows)||count($rows)>3)throw new \InvalidArgumentException('Tender bounds');
        $out=[];$refs=[];$sum=0;
        foreach($rows as $r){
            $m=$r['method']??null;$v=$r['amount_minor']??null;$ref=$r['reference']??null;$sha=$r['document_sha256']??null;
            if(!is_string($m)||!isset(self::ACCOUNTS[$m])||isset($out[$m])||!is_int($v)||$v<1||$v>FinanceControlPolicy::MAX-$sum||
                !is_string($ref)||!preg_match('/\A[A-Za-z0-9._-]{1,80}\z/',$ref)||isset($refs[$ref])||
                !is_string($sha)||!preg_match('/\A[a-f0-9]{64}\z/',$sha))throw new \InvalidArgumentException('Tender evidence');
            $out[$m]=['method'=>$m,'amount_minor'=>$v,'reference'=>$ref,'document_sha256'=>$sha];$refs[$ref]=true;$sum+=$v;
        }
        ksort($out,SORT_STRING);return array_values($out);
    }
    public static function total(array $rows): int{return array_sum(array_column(self::normalize($rows),'amount_minor'));}
    public static function decode(?string $json): array
    {
        if($json===null)return [];
        $rows=json_decode($json,true,512,JSON_THROW_ON_ERROR);
        if(!is_array($rows))throw new \InvalidArgumentException('Tender document');
        return self::normalize($rows);
    }
    public static function issue(int $total,int $tax,int $service,int $cash,array $rows): array
    {
        $rows=self::normalize($rows);$noncash=self::total($rows);
        if($cash<0||$cash>FinanceControlPolicy::MAX-$noncash)throw new \InvalidArgumentException('Deposit overflow');
        $lines=PosCreditPolicy::issue($total,$tax,$service,$cash+$noncash);
        $lines=array_values(array_filter($lines,fn($l)=>$l['account']!=='cash'));
        if($cash)$lines[]=['account'=>'cash','debit'=>$cash,'credit'=>0];
        foreach($rows as $r)$lines[]=['account'=>self::ACCOUNTS[$r['method']],'debit'=>$r['amount_minor'],'credit'=>0];
        usort($lines,fn($a,$b)=>strcmp($a['account'],$b['account']));FinanceControlPolicy::trial([$lines]);return $lines;
    }
    public static function refund(array $original,array $refund): void
    {
        $original=self::normalize($original);$refund=self::normalize($refund);
        if(count($original)!==count($refund))throw new \InvalidArgumentException('Refund evidence incomplete');
        foreach($original as $i=>$r){
            $f=$refund[$i];
            if($f['method']!==$r['method']||$f['amount_minor']!==$r['amount_minor']||
                $f['reference']===$r['reference']||$f['document_sha256']===$r['document_sha256'])
                throw new \InvalidArgumentException('Refund must match original amount and independent evidence');
        }
    }
}
