<?php
require __DIR__.'/../app/Services/AccountingPolicy.php';require __DIR__.'/../app/Services/HistoricalTenderPolicy.php';
use App\Services\HistoricalTenderPolicy as P;use App\Services\AccountingPolicy as A;
$n=0;function check(bool $v,string $name):void{global $n;if(!$v)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
$a=['id'=>1,'method'=>'cash','amount'=>'70.00','tendered_amount'=>'100.00'];$b=['id'=>2,'method'=>'card','amount'=>'30.00','tendered_amount'=>'30.00'];$r=['status'=>'approved','approved_by'=>1,'approved_at'=>'2026-01-01','amount'=>'100.00'];
$f=fn($payments=null,$refunds=[],$status='completed',$payment='paid',$paid='130.00',$change='30.00')=>P::plan('100.00','10.00','5.00',$paid,$change,$status,$payment,$payments??[$a,$b],$refunds);
check(count($f()['sale'])===5&&$f()['reversal']===null,'mixed tender with exact cash change');
check($f([$a,$b],[$r],'cancelled','refunded')['reversal']===A::reverse($f()['sale']),'exact full refund reversal');
reject(fn()=>$f([$a]),'missing tender');reject(fn()=>$f([$a,$a]),'duplicate tender');
reject(fn()=>$f([$a,array_replace($b,['tendered_amount'=>'31.00'])]),'noncash over-tender');
reject(fn()=>$f([$a,$b],[],'processing'),'nonterminal order');reject(fn()=>$f([$a,$b],[$r]),'paid with refund');
reject(fn()=>$f([$a,$b],[],'cancelled','refunded'),'refund absent');reject(fn()=>$f([$a,$b],[array_replace($r,['amount'=>'99.00'])],'cancelled','refunded'),'partial refund');
reject(fn()=>$f([$a,$b],[],'completed','paid','130.00','29.99'),'change mismatch');
for($i=1;$i<=1000;$i++){ $s=P::plan((string)$i,'0','0',(string)($i+1),'1','completed','paid',[['id'=>1,'method'=>'cash','amount'=>(string)$i,'tendered_amount'=>(string)($i+1)]],[]);if(A::reverse(A::reverse($s['sale']))!==$s['sale'])throw new RuntimeException('Drift');}
check(true,'1000 historical tender cases');echo "$n checks passed\n";
