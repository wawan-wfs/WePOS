<?php
require __DIR__.'/../app/Services/AccountingPolicy.php';
use App\Services\AccountingPolicy as P;
$n=0;
function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $fn,string $name):void{try{$fn();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
check(P::minor('100.01')===10001,'exact decimal');
foreach([1.1,'1e3','-1','1.001','10000000000000'] as $v)reject(fn()=>P::minor($v),'invalid decimal '.json_encode($v));
$pay=[['method'=>'cash','amount'=>'80.00'],['method'=>'qris','amount'=>'20.00']];
$l=P::sale('100.00','10.00','5.00',$pay);
check(array_sum(array_column($l,'debit'))===10000&&array_sum(array_column($l,'credit'))===10000,'balanced split tender');
check(array_column($l,'credit','account')['sales_revenue']===8500,'tax and service separated');
check(array_column($l,'debit','account')['qris_clearing']===2000,'unverified tender in clearing');
check(P::reverse(P::reverse($l))===$l,'reversal involution');
reject(fn()=>P::sale('99.00','10.00','5.00',$pay),'payment mismatch');
reject(fn()=>P::sale('100.00','99.00','5.00',$pay),'tax/service overflow');
reject(fn()=>P::sale('100.00','0','0',[['method'=>'bank','amount'=>'100.00']]),'unknown tender');
reject(fn()=>P::balanced([['account'=>'cash','debit'=>1,'credit'=>1],['account'=>'sales_revenue','debit'=>0,'credit'=>1]]),'two-sided line');
check(P::extendedCost(123,7)===861,'approved cost multiplication');
reject(fn()=>P::extendedCost(P::MAX,2),'cost overflow');
check(P::credit(10000,5000,' cn-001 ',str_repeat('a',64))==='CN-001','normalized credit evidence');
reject(fn()=>P::credit(10000,10001,'CN-1',str_repeat('a',64)),'credit exceeds return');
reject(fn()=>P::credit(10000,5000,'CN-1','fake'),'document digest required');
for($i=1;$i<=2000;$i++){$v=P::sale((string)$i,'0','0',[['method'=>'cash','amount'=>(string)$i]]);if(P::reverse(P::reverse($v))!==$v)throw new RuntimeException('property');}
check(true,'2000 journal reversals');echo "$n checks passed\n";
