<?php
require __DIR__.'/../app/Services/FinanceControlPolicy.php';require __DIR__.'/../app/Services/LedgerPeriodPolicy.php';
use App\Services\{FinanceControlPolicy as F,LedgerPeriodPolicy as P};
$n=0;function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
$e=[['date'=>'2026-01-01','lines'=>F::pair('cash','capital',100)],['date'=>'2026-02-01','lines'=>F::pair('cash','sales_revenue',50)],['date'=>'2026-03-01','lines'=>F::pair('bank','cash',25)]];
$r=P::report($e,'2026-02-01','2026-02-28');$a=array_column($r['accounts'],null,'account');
check($a['cash']['opening_minor']===100&&$a['cash']['closing_minor']===150,'opening movement closing');
check(!isset($a['bank'])&&$r['closing_entries']===2,'future excluded');
check($r['movement_debit']===$r['movement_credit'],'balanced period');
reject(fn()=>P::report($e,'2026-02-30','2026-03-01'),'invalid date');
reject(fn()=>P::report($e,'2026-03-01','2026-02-01'),'reverse dates');
check(P::report([],'2026-02-01','2026-02-28')['accounts']===[],'empty period');
for($i=1;$i<=1000;$i++){ $v=P::report([['date'=>'2026-01-01','lines'=>F::pair('cash','capital',$i)],['date'=>'2026-02-01','lines'=>F::pair('cash','sales_revenue',$i)]],'2026-02-01','2026-02-28');if(array_column($v['accounts'],'closing_minor','account')['cash']!==2*$i)throw new RuntimeException('Period drift');}
check(true,'1000 period conservation cases');echo "$n checks passed\n";
