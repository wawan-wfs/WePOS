<?php
require __DIR__.'/../app/Services/AccountingPolicy.php';
require __DIR__.'/../app/Services/ProcurementPostingPolicy.php';
use App\Services\ProcurementPostingPolicy as P;
$n=0;
function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
$a=P::invoice(10000,10000);check(array_column($a,'credit','account')['supplier_payable']===10000,'invoice recognizes AP');
reject(fn()=>P::invoice(10000,9999),'invoice variance blocked');
reject(fn()=>P::invoice(0,0),'zero invoice');
$b=P::credit(10000,2000,8000);check(array_column($b,'debit','account')['supplier_payable']===8000,'credit recognizes reduction');
reject(fn()=>P::credit(10000,2000,8001),'credit exceeds open invoice');
reject(fn()=>P::credit(10000,-1,1),'negative applied');
$c=P::reverseCredit($b,8000);check(array_column($c,'credit','account')['supplier_payable']===8000,'exact credit reversal');
reject(fn()=>P::reverseCredit($a,10000),'not original credit');
reject(fn()=>P::reverseCredit($b,7000),'changed original amount');
for($i=1;$i<=1000;$i++){ $a=P::invoice($i,$i);$b=P::credit($i,0,$i);$c=P::reverseCredit($b,$i);foreach([$a,$b,$c] as $l){if(array_sum(array_column($l,'debit'))!==array_sum(array_column($l,'credit')))throw new RuntimeException('unbalanced');}}
check(true,'1000 invoice credit reversal round trips');echo "$n checks passed\n";
