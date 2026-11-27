<?php
require __DIR__.'/../app/Services/FinanceControlPolicy.php';require __DIR__.'/../app/Services/PosCreditPolicy.php';require __DIR__.'/../app/Services/CreditCashPolicy.php';
use App\Services\{FinanceControlPolicy as F,PosCreditPolicy as P,CreditCashPolicy as C};
$n=0;function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
$l=P::issue(1000,100,50,300);$m=array_column($l,'debit','account');
check($m['cash']===300&&$m['accounts_receivable']===700&&F::trial([$l])['credit']===1000,'mixed cash/credit issue');
check(P::reversal(P::reversal($l))===$l,'exact mixed reversal');
reject(fn()=>P::issue(1000,100,50,1000),'no zero AR issue');
reject(fn()=>P::issue(1000,100,50,-1),'negative cash');
check(C::movement('issue',1000,300,false)===300,'issue drawer deposit');
check(C::movement('void',700,300,false)===-300,'void drawer refund');
check(C::movement('collection',400,300,true)===400,'cash collection');
check(C::movement('collection_reverse',400,300,true)===-400,'cash reversal');
check(C::movement('collection',400,300,false)===0,'external collection no cash');
check(C::decimal(123456789) === '1234567.89','exact decimal');
reject(fn()=>C::movement('issue',1000,1000,false),'reject all cash');
for($i=1;$i<=2000;$i++){ $total=$i+100;$cash=$i;$a=P::issue($total,0,0,$cash);$r=P::reversal($a);$net=F::trial([$a,$r]);foreach($net['accounts'] as $v)if($v['debit']!==$v['credit'])throw new RuntimeException('Conservation');if(C::movement('issue',$total,$cash,false)+C::movement('void',100,$cash,false)!==0)throw new RuntimeException('Drawer drift');}
check(true,'2000 mixed cash conservation cases');echo "$n checks passed\n";
