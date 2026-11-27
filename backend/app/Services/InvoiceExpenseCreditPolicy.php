<?php
namespace App\Services;

/** Credits against the exact nonrecoverable tax and freight expense originally posted. */
final class InvoiceExpenseCreditPolicy
{
    public static function lines(int $tax,int $freight,int $amount,bool $reverse=false): array
    {
        if($tax<0||$freight<0||$tax>FinanceControlPolicy::MAX||$freight>FinanceControlPolicy::MAX-$tax||
            $amount<1||$tax+$freight!==$amount)throw new \InvalidArgumentException('Invalid expense correction');
        $lines=[['account'=>'supplier_payable','debit'=>$amount,'credit'=>0]];
        foreach(['purchase_tax_expense'=>$tax,'freight_expense'=>$freight] as $account=>$value)
            if($value)$lines[]=['account'=>$account,'debit'=>0,'credit'=>$value];
        usort($lines,fn($a,$b)=>strcmp($a['account'],$b['account']));
        FinanceControlPolicy::trial([$lines]);
        return $reverse?array_map(fn($l)=>['account'=>$l['account'],'debit'=>$l['credit'],'credit'=>$l['debit']],$lines):$lines;
    }
    public static function remaining(int $tax,int $freight,array $events): array
    {
        if($tax<0||$freight<0||$tax>FinanceControlPolicy::MAX||$freight>FinanceControlPolicy::MAX-$tax||count($events)>1000)
            throw new \InvalidArgumentException('Expense bounds');
        $active=[];$last=0;$t=$tax;$f=$freight;
        foreach($events as $e){
            $id=$e['id'];$kind=$e['kind'];$x=$e['tax_minor'];$y=$e['freight_minor'];$r=$e['reverses_id'];
            if(!is_int($id)||$id<=$last||!is_int($x)||!is_int($y)||$x<0||$y<0||$x>FinanceControlPolicy::MAX||$y>FinanceControlPolicy::MAX-$x||$x+$y<1)
                throw new \InvalidArgumentException('Invalid expense event');
            if($kind==='expense_credit'){
                if($r!==null||$x>$t||$y>$f)throw new \InvalidArgumentException('Expense capacity');
                $active[$id]=[$x,$y];$t-=$x;$f-=$y;
            }elseif($kind==='expense_reverse'){
                if(!is_int($r)||($active[$r]??null)!==[$x,$y])throw new \InvalidArgumentException('Invalid expense reversal');
                unset($active[$r]);$t+=$x;$f+=$y;
            }else throw new \InvalidArgumentException('Unknown expense event');
            $last=$id;
        }
        return ['tax_minor'=>$t,'freight_minor'=>$f];
    }
}
