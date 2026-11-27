<?php
namespace App\Services;

/** No tender is created by credit issuance or documented external collections. */
final class PosCreditPolicy
{
    public static function issue(int $total,int $tax,int $service,int $cash=0): array
    {
        if($total<1||$total>FinanceControlPolicy::MAX||$tax<0||$service<0||$tax>$total||$service>$total-$tax||$cash<0||$cash>=$total)throw new \InvalidArgumentException('Credit total');
        $lines=[['account'=>'accounts_receivable','debit'=>$total-$cash,'credit'=>0]];
        if($cash)$lines[]=['account'=>'cash','debit'=>$cash,'credit'=>0];
        foreach(['sales_revenue'=>$total-$tax-$service,'tax_payable'=>$tax,'service_charge_clearing'=>$service] as $a=>$v)if($v)$lines[]=['account'=>$a,'debit'=>0,'credit'=>$v];
        usort($lines,fn($a,$b)=>strcmp($a['account'],$b['account']));FinanceControlPolicy::trial([$lines]);return $lines;
    }
    public static function reversal(array $lines): array
    {
        FinanceControlPolicy::trial([$lines]);return array_map(fn($l)=>['account'=>$l['account'],'debit'=>$l['credit'],'credit'=>$l['debit']],$lines);
    }
    public static function replay(int $total,array $events): array
    {
        if($total<1||$total>FinanceControlPolicy::MAX||count($events)>1000)throw new \InvalidArgumentException('Credit bounds');
        $balance=$total;$active=[];$last=0;$void=false;
        foreach($events as $e){
            $id=$e['id'];$kind=$e['kind'];$amount=$e['amount_minor'];$original=$e['reverses_id'];
            if($void||!is_int($id)||$id<=$last||!is_int($amount)||$amount<1||$amount>$total)throw new \InvalidArgumentException('Credit event');
            if($kind==='collection'){
                if($original!==null||$amount>$balance)throw new \InvalidArgumentException('Overcollection');$active[$id]=$amount;$balance-=$amount;
            }elseif($kind==='collection_reverse'){
                if(!is_int($original)||($active[$original]??null)!==$amount)throw new \InvalidArgumentException('Wrong reversal');unset($active[$original]);$balance+=$amount;
            }elseif($kind==='void'){
                if($original!==null||$amount!==$total||$balance!==$total||$active)throw new \InvalidArgumentException('Reverse collections before void');$void=true;$balance=0;
            }else throw new \InvalidArgumentException('Unknown event');
            $last=$id;
        }
        return ['outstanding_minor'=>$balance,'collected_minor'=>$void?0:$total-$balance,'state'=>$void?'void':($balance===0?'settled':($balance===$total?'open':'partial'))];
    }
}
