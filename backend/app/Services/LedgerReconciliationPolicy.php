<?php
namespace App\Services;

/** A balanced trial is not proof of source coverage. Reconcile independent subledger balances. */
final class LedgerReconciliationPolicy
{
    public static function add(int $a,int $b): int
    {
        if($a<0||$b<0||$a>FinanceControlPolicy::MAX||$b>FinanceControlPolicy::MAX-$a)throw new \InvalidArgumentException('Subledger overflow');
        return $a+$b;
    }
    public static function compare(array $trial,int $inventory,int $payable,int $receivable): array
    {
        $expected=['inventory'=>$inventory,'supplier_payable'=>-$payable,'accounts_receivable'=>$receivable];
        $seen=[];$actual=[];
        foreach($trial['accounts'] as $line){
            $a=$line['account'];
            if(isset($seen[$a]))throw new \InvalidArgumentException('Duplicate account');
            $seen[$a]=true;$actual[$a]=$line['debit']-$line['credit'];
        }
        $out=[];
        foreach($expected as $a=>$n){
            if(abs($n)>FinanceControlPolicy::MAX||($actual[$a]??0)!==$n)throw new \InvalidArgumentException('Subledger differs: '.$a);
            $out[$a]=['journal_minor'=>$n,'source_minor'=>$n];
        }
        return $out;
    }
}
