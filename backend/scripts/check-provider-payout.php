<?php
require __DIR__.'/../app/Services/FinanceControlPolicy.php';require __DIR__.'/../app/Services/PosCreditPolicy.php';require __DIR__.'/../app/Services/ProviderPayoutPolicy.php';
use App\Services\{FinanceControlPolicy as F,PosCreditPolicy as C,ProviderPayoutPolicy as P};
$n=0;function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
$l=P::posting(1000,970,30);$d=array_column($l,'debit','account');
check($d['bank']===970&&$d['provider_fee_expense']===30,'gross/net/fee allocation');
check(F::trial([$l])['credit']===1000,'balanced payout');
check(P::posting(1000,970,30,true)===C::reversal($l),'original reversal');
check(count(P::posting(1000,1000,0))===2,'zero fee');
reject(fn()=>P::posting(1000,970,31),'wrong fee');
reject(fn()=>P::posting(1000,1001,0),'net above gross');
reject(fn()=>P::posting(1000,0,1000),'zero net');
for($i=1;$i<=1000;$i++){ $a=P::posting(2*$i,$i,$i);foreach(F::trial([$a,P::posting(2*$i,$i,$i,true)])['accounts'] as $v)if($v['credit']!==$v['debit'])throw new RuntimeException('Drift');}
check(true,'1000 payout conservation cases');echo "$n checks passed\n";
