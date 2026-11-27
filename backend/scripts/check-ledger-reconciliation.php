<?php
require __DIR__.'/../app/Services/FinanceControlPolicy.php';require __DIR__.'/../app/Services/LedgerReconciliationPolicy.php';
use App\Services\{FinanceControlPolicy as F,LedgerReconciliationPolicy as P};
$n=0;function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
$t=F::trial([F::pair('inventory','opening_equity',500),F::pair('goods_received_clearing','supplier_payable',300),F::pair('accounts_receivable','sales_revenue',200)]);
check(P::compare($t,500,300,200)['supplier_payable']['source_minor']===-300,'three independently matched balances');
reject(fn()=>P::compare($t,499,300,200),'inventory discrepancy');
reject(fn()=>P::compare($t,500,299,200),'payable discrepancy');
reject(fn()=>P::compare($t,500,300,201),'receivable discrepancy');
reject(fn()=>P::add(F::MAX,1),'overflow');
check(P::compare(F::trial([]),0,0,0)['inventory']['source_minor']===0,'empty enrolled scope');
for($i=1;$i<=1000;$i++){ $x=F::trial([F::pair('inventory','opening_equity',$i),F::pair('accounts_receivable','sales_revenue',2*$i),F::pair('goods_received_clearing','supplier_payable',3*$i)]);P::compare($x,$i,3*$i,2*$i);}
check(true,'1000 reconciled trials');echo "$n checks passed\n";
