<?php
require __DIR__.'/../app/Services/FinanceControlPolicy.php';require __DIR__.'/../app/Services/PosCreditPolicy.php';
use App\Services\PosCreditPolicy as P;use App\Services\FinanceControlPolicy as F;
$n=0;function check(bool $v,string $name):void{global $n;if(!$v)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
function event(int $id,string $kind,int $amount,?int $original=null):array{return ['id'=>$id,'kind'=>$kind,'amount_minor'=>$amount,'reverses_id'=>$original];}
$l=P::issue(1000,100,50);check(F::trial([$l])['debit']===1000&&!in_array('cash',array_column($l,'account')),'issue AR not cash');
reject(fn()=>P::issue(100,90,20),'invalid tax/service');
check(P::replay(1000,[])['state']==='open','open credit');$a=event(1,'collection',400);$b=event(2,'collection',600);
check(P::replay(1000,[$a])['state']==='partial','partial collection');check(P::replay(1000,[$a,$b])['state']==='settled','settled credit');
reject(fn()=>P::replay(1000,[$a,event(2,'collection',601)]),'overcollection');
reject(fn()=>P::replay(1000,[$a,event(2,'collection_reverse',399,1)]),'wrong reversal amount');
$r=event(2,'collection_reverse',400,1);check(P::replay(1000,[$a,$r])['state']==='open','original collection reversal');
reject(fn()=>P::replay(1000,[$a,$r,event(3,'collection_reverse',400,1)]),'double reversal');
reject(fn()=>P::replay(1000,[$a,event(2,'void',1000)]),'void with active collections');
$v=event(3,'void',1000);check(P::replay(1000,[$a,$r,$v])['state']==='void','void after reversal');
reject(fn()=>P::replay(1000,[$a,$r,$v,event(4,'collection',1)]),'no collection after void');
check(P::reversal(P::reversal($l))===$l,'exact revenue reversal');
for($i=1;$i<=2000;$i++){ $e=event(1,'collection',$i);$s=P::replay($i+1,[$e,event(2,'collection_reverse',$i,1)]);if($s['outstanding_minor']!==$i+1)throw new RuntimeException('Conservation'); }
check(true,'2000 lifecycle cases');echo "$n checks passed\n";
