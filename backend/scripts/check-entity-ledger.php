<?php
require __DIR__.'/../app/Services/FinanceControlPolicy.php';
require __DIR__.'/../app/Services/EntityLedgerPolicy.php';
use App\Services\EntityLedgerPolicy as P;
use App\Services\FinanceControlPolicy as F;
$n=0;
function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
$a=['account'=>'cash','debit'=>100,'credit'=>0];$b=['account'=>'bank','debit'=>200,'credit'=>0];$c=['account'=>'capital','debit'=>0,'credit'=>300];
check(P::opening([$c,$a,$b],300)===[$b,$c,$a],'canonical opening');
reject(fn()=>P::opening([$a,$c],300),'unbalanced opening');
reject(fn()=>P::opening([$a,$b,$c],299),'declared amount mismatch');
reject(fn()=>P::opening([$a,$a,$c],300),'duplicate account');
reject(fn()=>P::opening([array_replace($a,['account'=>'inventory']),$b,$c],300),'inventory subledger excluded');
reject(fn()=>P::opening([array_replace($a,['account'=>'accounts_receivable']),$b,$c],300),'AR subledger excluded');
reject(fn()=>P::opening([$a,$b,array_replace($c,['account'=>'supplier_payable'])],300),'AP subledger excluded');
reject(fn()=>P::opening([array_replace($a,['account'=>'capital']),$b,array_replace($c,['account'=>'other_liabilities'])],300),'wrong account side');
$ap=P::bank('ap_bank_match',100,100);$ar=P::bank('ar_bank_match',100,100);
check(F::trial([$ap,$ar])['debit']===200,'balanced bank matches');
reject(fn()=>P::bank('ap_bank_match',99,100),'partial bank match refused');
reject(fn()=>P::bank('ar_bank_match',101,100),'excess bank match refused');
reject(fn()=>P::bank('ar_bank_match',0,0),'zero match refused');
check(P::reverse(P::reverse($ap))===$ap,'exact reversal');
reject(fn()=>P::reverse([$a,$b,$c]),'opening cannot use bank reversal');
check(P::aging('2026-11-27','2026-11-27',100)==='current','due today');
check(P::aging('2026-11-27','2026-10-28',100)==='1_30','30 days');
check(P::aging('2026-11-27','2026-10-27',100)==='31_60','31 days');
check(P::aging('2026-11-27','2026-09-27',100)==='61_90','61 days');
check(P::aging('2026-11-27','2026-08-28',100)==='over_90','91 days');
check(P::aging('2026-11-27',null,100)==='unknown_due','missing due not inferred');
check(P::aging('2026-11-27','2026-10-28',0)==='closed','paid closed');
reject(fn()=>P::aging('2026-11-27','2026-02-30',100),'invalid due date');
for($i=1;$i<=2000;$i++){ $l=P::bank('ap_bank_match',$i,$i);$t=F::trial([$l,P::reverse($l)]);foreach($t['accounts'] as $r)if($r['debit']!==$r['credit'])throw new RuntimeException('Reversal drift');}
check(true,'2000 bank reversal cases');echo "$n checks passed\n";
