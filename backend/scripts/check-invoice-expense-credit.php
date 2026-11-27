<?php
require __DIR__.'/../app/Services/FinanceControlPolicy.php';require __DIR__.'/../app/Services/InvoiceExpenseCreditPolicy.php';
use App\Services\{FinanceControlPolicy as F,InvoiceExpenseCreditPolicy as P};
$n=0;function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
function event(int $id,string $kind,int $tax,int $freight,?int $r=null):array{return ['id'=>$id,'kind'=>$kind,'tax_minor'=>$tax,'freight_minor'=>$freight,'reverses_id'=>$r];}
$a=event(1,'expense_credit',20,30);$r=event(2,'expense_reverse',20,30,1);
check(P::remaining(100,100,[$a])===['tax_minor'=>80,'freight_minor'=>70],'partial expense cap');
check(P::remaining(100,100,[$a,$r])===['tax_minor'=>100,'freight_minor'=>100],'original component reversal');
reject(fn()=>P::remaining(100,100,[$a,event(2,'expense_credit',81,1)]),'tax cap');
reject(fn()=>P::remaining(100,100,[$a,event(2,'expense_credit',1,71)]),'freight cap');
reject(fn()=>P::remaining(100,100,[$a,event(2,'expense_reverse',30,20,1)]),'component swap');
reject(fn()=>P::remaining(100,100,[$a,$r,event(3,'expense_reverse',20,30,1)]),'double reversal');
reject(fn()=>P::lines(20,30,51),'amount mismatch');
$l=P::lines(20,30,50);check(F::trial([$l])['debit']===50,'balanced expense credit');
check(F::outstanding(100,[['id'=>1,'kind'=>'expense_credit','amount_minor'=>50,'reverses_id'=>null]])===50,'shared payable cap');
reject(fn()=>F::outstanding(100,[['id'=>1,'kind'=>'expense_credit','amount_minor'=>50,'reverses_id'=>null],['id'=>2,'kind'=>'payment','amount_minor'=>51,'reverses_id'=>null]]),'payment cannot overapply after correction');
for($i=1;$i<=2000;$i++){ $a=event(1,'expense_credit',$i,2*$i);$r=event(2,'expense_reverse',$i,2*$i,1);$x=P::remaining($i,2*$i,[$a,$r]);if($x!==['tax_minor'=>$i,'freight_minor'=>2*$i])throw new RuntimeException('Component drift');}
check(true,'2000 component reversal cases');echo "$n checks passed\n";
