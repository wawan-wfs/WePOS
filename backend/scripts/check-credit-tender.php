<?php
require __DIR__.'/../app/Services/FinanceControlPolicy.php';require __DIR__.'/../app/Services/PosCreditPolicy.php';require __DIR__.'/../app/Services/CreditTenderPolicy.php';
use App\Services\{FinanceControlPolicy as F,PosCreditPolicy as P,CreditTenderPolicy as T};
$n=0;function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
function row(string $m,int $v,string $ref,string $sha='a'):array{return ['method'=>$m,'amount_minor'=>$v,'reference'=>$ref,'document_sha256'=>str_repeat($sha,64)];}
$r=[row('qris',200,'Q'),row('card',100,'C'),row('transfer',100,'T')];
$l=T::issue(1000,100,50,200,$r);$d=array_column($l,'debit','account');
check($d['cash']===200&&$d['accounts_receivable']===400&&$d['qris_clearing']===200&&$d['card_clearing']===100&&$d['transfer_clearing']===100,'four-way deposit plus AR');
check(F::trial([$l])['debit']===1000,'balanced issue');
check(T::issue(1000,100,50,200,[])===P::issue(1000,100,50,200),'legacy cash stable');
reject(fn()=>T::issue(600,0,0,200,$r),'zero AR rejected');
reject(fn()=>T::normalize([row('cash',1,'C')]),'unsupported tender');
reject(fn()=>T::normalize([row('card',1,'C'),row('card',2,'D')]),'duplicate method');
reject(fn()=>T::normalize([row('card',1,'C'),row('qris',2,'C')]),'duplicate reference');
reject(fn()=>T::normalize([row('card',0,'C')]),'zero amount');
$f=[row('card',100,'RC','b'),row('qris',200,'RQ','b'),row('transfer',100,'RT','b')];T::refund($r,$f);check(true,'exact refund components');
reject(fn()=>T::refund($r,$r),'original evidence cannot refund itself');
reject(fn()=>T::refund($r,array_slice($f,1)),'missing refund');
reject(fn()=>T::refund($r,array_replace($f,[0=>row('card',101,'RC','b')])),'amount mismatch');
for($i=1;$i<=2000;$i++){ $x=T::issue(4*$i+1,0,0,$i,[row('qris',$i,'A'),row('card',$i,'B'),row('transfer',$i,'C')]);foreach(F::trial([$x,P::reversal($x)])['accounts'] as $a)if($a['debit']!==$a['credit'])throw new RuntimeException('Drift');}
check(true,'2000 tender conservation cases');echo "$n checks passed\n";
