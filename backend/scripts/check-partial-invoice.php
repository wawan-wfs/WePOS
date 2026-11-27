<?php
require __DIR__.'/../app/Services/FinanceControlPolicy.php';require __DIR__.'/../app/Services/PartialInvoicePolicy.php';
use App\Services\PartialInvoicePolicy as P;
use App\Services\FinanceControlPolicy as F;
$n=0;
function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
$r=[1=>['quantity'=>10,'unit_minor'=>100],2=>['quantity'=>5,'unit_minor'=>200]];$a=['ledger_id'=>1,'quantity'=>4,'unit_minor'=>100];$b=['ledger_id'=>2,'quantity'=>2,'unit_minor'=>200];
check(P::match($r,[],[$a],10,20,430)['goods_minor']===400,'partial line and charges');
check(P::match($r,[1=>6],[$a],0,0,400)['total_minor']===400,'remaining exact quantity');
reject(fn()=>P::match($r,[1=>7],[$a],0,0,400),'overinvoice');
reject(fn()=>P::match($r,[],[$a,$a],0,0,800),'duplicate line');
reject(fn()=>P::match($r,[],[array_replace($a,['unit_minor'=>101])],0,0,404),'price variance');
reject(fn()=>P::match($r,[],[array_replace($a,['ledger_id'=>3])],0,0,400),'foreign receipt line');
reject(fn()=>P::match($r,[],[$a],-1,0,399),'negative tax');
reject(fn()=>P::match($r,[],[$a],10,20,429),'mismatched total');
check(P::match($r,[],[$b,$a],0,0,800)['lines']===[$a,$b],'canonical order');
$t=F::trial([P::posting(400,10,20,430)]);check($t['debit']===$t['credit']&&$t['debit']===430,'balanced expense posting');
reject(fn()=>P::posting(400,10,20,400),'bad posting');
reject(fn()=>P::posting(F::MAX,1,0,F::MAX),'overflow');
for($i=1;$i<=1000;$i++){$m=P::match([1=>['quantity'=>$i+1,'unit_minor'=>100]],[1=>1],[['ledger_id'=>1,'quantity'=>$i,'unit_minor'=>100]],10,20,$i*100+30);if(F::trial([P::posting($m['goods_minor'],10,20,$m['total_minor'])])['debit']!==$i*100+30)throw new RuntimeException('Conservation');}
check(true,'1000 partial conservation cases');echo "$n checks passed\n";
