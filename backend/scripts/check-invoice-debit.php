<?php
require __DIR__.'/../app/Services/FinanceControlPolicy.php';require __DIR__.'/../app/Services/InvoiceExpenseCreditPolicy.php';
use App\Services\{FinanceControlPolicy as F,InvoiceExpenseCreditPolicy as P};
$n=0;function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
function ev(int $id,string $kind,int $amount,?int $r=null):array{return ['id'=>$id,'kind'=>$kind,'amount_minor'=>$amount,'reverses_id'=>$r];}
$d=ev(1,'expense_debit',50);$p=ev(2,'payment',120);
check(F::outstanding(100,[$d])===150,'debit increases principal');
check(F::outstanding(100,[$d,$p])===30,'payment shares enlarged outstanding');
reject(fn()=>F::outstanding(100,[$d,$p,ev(3,'expense_debit_reverse',50,1)]),'paid debit cannot reverse');
check(F::outstanding(100,[$d,$p,ev(3,'payment_reverse',120,2),ev(4,'expense_debit_reverse',50,1)])===100,'reverse payment before debit');
reject(fn()=>F::outstanding(100,[$d,ev(2,'expense_debit_reverse',49,1)]),'exact original reversal');
reject(fn()=>F::outstanding(F::MAX,[$d]),'principal overflow');
$l=P::lines(20,30,50,true);check(array_column($l,'credit','account')['supplier_payable']===50,'debit charges increase payable');
for($i=1;$i<=1000;$i++){if(F::outstanding(100,[ev(1,'expense_debit',$i),ev(2,'expense_debit_reverse',$i,1)])!==100)throw new RuntimeException('Drift');}
check(true,'1000 debit adjustment conservation cases');echo "$n checks passed\n";
