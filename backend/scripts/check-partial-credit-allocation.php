<?php
require __DIR__.'/../app/Services/FinanceControlPolicy.php';require __DIR__.'/../app/Services/PartialCreditAllocationPolicy.php';
use App\Services\PartialCreditAllocationPolicy as P;
$n=0;function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
$r=[5=>['receipt_ledger_id'=>1,'quantity'=>4,'unit_minor'=>100]];
$i=[10=>[1=>['quantity'=>3,'unit_minor'=>100]],11=>[1=>['quantity'=>3,'unit_minor'=>100]]];
$a=['invoice_id'=>10,'return_ledger_id'=>5,'quantity'=>2];$b=['invoice_id'=>11,'return_ledger_id'=>5,'quantity'=>2];
$m=P::allocate($r,$i,[],[$b,$a],400);check(array_keys($m)===[10,11]&&$m[10][0]['amount_minor']===200,'split across two explicit invoices');
reject(fn()=>P::allocate($r,$i,[],[$a],200),'incomplete return');
reject(fn()=>P::allocate($r,$i,[],[$a,$a],400),'duplicate allocation');
reject(fn()=>P::allocate($r,$i,[10=>[1=>2]],[$a,$b],400),'prior active credit cap');
reject(fn()=>P::allocate($r,$i,[],[array_replace($a,['invoice_id'=>99]),$b],400),'foreign invoice');
reject(fn()=>P::allocate($r,$i,[],[array_replace($a,['return_ledger_id'=>9]),$b],400),'foreign return');
reject(fn()=>P::allocate($r,$i,[],[$a,$b],399),'wrong credit amount');
reject(fn()=>P::allocate($r,[10=>[1=>['quantity'=>3,'unit_minor'=>101]],11=>$i[11]],[],[$a,$b],400),'price mismatch');
reject(fn()=>P::allocate($r,$i,[],[array_replace($a,['quantity'=>3]),$b],500),'over-return');
for($j=1;$j<=2000;$j++){ $rr=[5=>['receipt_ledger_id'=>1,'quantity'=>2*$j,'unit_minor'=>100]];$ii=[10=>[1=>['quantity'=>$j,'unit_minor'=>100]],11=>[1=>['quantity'=>$j,'unit_minor'=>100]]];$m=P::allocate($rr,$ii,[],[array_replace($a,['quantity'=>$j]),array_replace($b,['quantity'=>$j])],200*$j);if($m[10][0]['amount_minor']+$m[11][0]['amount_minor']!==200*$j)throw new RuntimeException('Conservation');}
check(true,'2000 split allocation cases');echo "$n checks passed\n";
