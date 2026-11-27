<?php
namespace App\Services;

/** Opening + posting period movements = closing; timestamps are posting dates, not economic effective dates. */
final class LedgerPeriodPolicy
{
    public static function date(string $v): string
    {
        $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$v,new \DateTimeZone('UTC'));
        if(!$d||$d->format('Y-m-d')!==$v)throw new \InvalidArgumentException('Invalid date');
        return $v;
    }
    public static function report(array $entries,string $from,string $to): array
    {
        self::date($from);self::date($to);
        if($to<$from||count($entries)>31000)throw new \InvalidArgumentException('Invalid period bounds');
        $opening=[];$moves=[];$closing=[];
        foreach($entries as $e){
            $date=self::date($e['date']);$lines=$e['lines'];
            FinanceControlPolicy::trial([$lines]);
            if($date<$from)$opening[]=$lines;
            elseif($date<=$to)$moves[]=$lines;
            if($date<=$to)$closing[]=$lines;
        }
        $o=FinanceControlPolicy::trial($opening);$m=FinanceControlPolicy::trial($moves);$c=FinanceControlPolicy::trial($closing);
        $out=[];
        foreach(['opening'=>$o,'movement'=>$m,'closing'=>$c] as $kind=>$trial)
            foreach($trial['accounts'] as $l){
                $a=$l['account'];$out[$a]??=['account'=>$a,'opening_minor'=>0,'debit_minor'=>0,'credit_minor'=>0,'closing_minor'=>0];
                if($kind==='movement'){$out[$a]['debit_minor']=$l['debit'];$out[$a]['credit_minor']=$l['credit'];}
                else $out[$a][$kind.'_minor']=$l['debit']-$l['credit'];
            }
        ksort($out,SORT_STRING);
        foreach($out as $r)if($r['opening_minor']+$r['debit_minor']-$r['credit_minor']!==$r['closing_minor'])
            throw new \InvalidArgumentException('Period conservation');
        return ['from'=>$from,'to'=>$to,'basis'=>'journal_posting_date','accounts'=>array_values($out),
            'opening_entries'=>count($opening),'movement_entries'=>count($moves),'closing_entries'=>count($closing),
            'movement_debit'=>$m['debit'],'movement_credit'=>$m['credit'],'full_entity_certified'=>false];
    }
}
