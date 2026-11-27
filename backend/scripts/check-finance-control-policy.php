<?php
require __DIR__.'/../app/Services/FinanceControlPolicy.php';
use App\Services\FinanceControlPolicy as P;
$n=0;
function check(bool $v,string $name):void{global $n;if(!$v)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
$r=[1=>['quantity'=>2,'unit_minor'=>100,'value_minor'=>200],2=>['quantity'=>3,'unit_minor'=>200,'value_minor'=>600]];
$a=['ledger_id'=>1,'quantity'=>2,'unit_minor'=>100];$b=['ledger_id'=>2,'quantity'=>3,'unit_minor'=>200];
check(P::matchInvoice($r,[$b,$a],800)===[$a,$b],'canonical full line match');
reject(fn()=>P::matchInvoice($r,[$a],200),'missing line');
reject(fn()=>P::matchInvoice($r,[$a,$a],400),'duplicate line');
reject(fn()=>P::matchInvoice($r,[$a,array_replace($b,['unit_minor'=>201])],803),'unit variance');
reject(fn()=>P::matchInvoice($r,[array_replace($a,['quantity'=>4,'unit_minor'=>50]),$b],800),'equal total cannot hide line variance');
reject(fn()=>P::matchInvoice($r,[$a,$b],799),'total variance');
function event(int $id,string $kind,int $amount,?int $ref=null):array{return ['id'=>$id,'kind'=>$kind,'amount_minor'=>$amount,'reverses_id'=>$ref];}
$e=[event(1,'payment',300),event(2,'credit_apply',200)];
check(P::outstanding(800,$e)===300,'payment and credit share cap');
check(P::outstanding(800,[...$e,event(3,'payment_reverse',300,1)])===600,'original payment reversal');
check(P::outstanding(800,[...$e,event(3,'credit_reverse',200,2)])===500,'original credit reversal');
reject(fn()=>P::outstanding(800,[...$e,event(3,'payment',301)]),'overpayment');
reject(fn()=>P::outstanding(800,[...$e,event(3,'payment_reverse',200,2)]),'wrong original kind');
reject(fn()=>P::outstanding(800,[...$e,event(3,'payment_reverse',299,1)]),'wrong original amount');
reject(fn()=>P::outstanding(800,[...$e,event(3,'credit_reverse',200,2),event(4,'credit_reverse',200,2)]),'duplicate reversal');
reject(fn()=>P::outstanding(800,[event(2,'payment',100),event(1,'payment',100)]),'out of order history');
$entries=[P::inventory('opening',1000),P::inventory('receipt',200),P::inventory('sale',300),P::inventory('refund',100),P::inventory('supplier_return',100)];
$t=P::trial($entries);$by=array_column($t['accounts'],null,'account');
check($t['debit']===$t['credit']&&$by['inventory']['debit']-$by['inventory']['credit']===900,'inventory trial balance');
check($by['cost_of_goods_sold']['debit']-$by['cost_of_goods_sold']['credit']===200,'net COGS');
check(P::inventory('receipt',0)===[],'zero cost no phantom posting');
reject(fn()=>P::trial([[['account'=>'cash','debit'=>100,'credit'=>0]]]),'unbalanced source');
reject(fn()=>P::pair('cash','cash',10),'same account pair');
reject(fn()=>P::pair('cash','inventory',P::MAX+1),'amount overflow');
for($i=1;$i<=2000;$i++){ $q=P::outstanding($i+2,[event(1,'payment',$i),event(2,'credit_apply',2),event(3,'payment_reverse',$i,1),event(4,'credit_reverse',2,2)]);if($q!==$i+2)throw new RuntimeException('conservation');$t=P::trial([P::inventory('opening',$i),P::inventory('sale',$i),P::inventory('refund',$i)]);if($t['debit']!==$t['credit'])throw new RuntimeException('unbalanced');}
check(true,'2000 combined conservation cases');echo "$n checks passed\n";
