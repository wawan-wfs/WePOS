<?php
require __DIR__.'/../app/Services/ProcurementPolicy.php';
use App\Services\ProcurementPolicy as P;
$n=0;
function check($ok,$name){global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function rejects($fn,$name){try{$fn();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
check(P::terminal('pending',1,1,'cancel',false)==='cancelled','requester cancellation');
check(P::terminal('pending',1,2,'reject',true)==='rejected','separate approver rejection');
check(P::terminal('pending',1,2,'approve',true)==='approved','separate approval');
rejects(fn()=>P::terminal('pending',1,1,'approve',true),'self approval');
rejects(fn()=>P::terminal('pending',1,2,'reject',false),'unprivileged rejection');
rejects(fn()=>P::terminal('pending',1,2,'cancel',true),'third party cancellation');
rejects(fn()=>P::terminal('approved',1,1,'cancel',true),'terminal replay');
check(P::location(false,false,null,null,'sale','sale',-1)===null,'legacy default unchanged');
check(P::location(true,true,4,null,'purchase_receipt_batch','in',3)===4,'routed receipt');
check(P::location(true,false,4,4,'supplier_return_batch','out',-3)===4,'original return with routing flag disabled');
rejects(fn()=>P::location(true,false,4,null,'purchase_receipt_batch','in',3),'flag off receipt');
rejects(fn()=>P::location(false,true,4,null,'purchase_receipt_batch','in',3),'untracked product');
rejects(fn()=>P::location(true,true,5,4,'supplier_return_batch','out',-3),'wrong original location');
rejects(fn()=>P::location(true,true,4,null,'sale','sale',-3),'unsupported sale override');
rejects(fn()=>P::location(true,true,4,null,'purchase_receipt_batch','in',-3),'wrong sign');
for($i=1;$i<=1000;$i++){if(P::location(true,true,$i,null,'purchase_receipt_batch','in',$i)!==$i||P::location(true,false,$i,$i,'supplier_return_batch','out',-$i)!==$i)throw new RuntimeException('routing property');}
check(true,'1000 routing round trips');
echo "$n checks passed\n";
