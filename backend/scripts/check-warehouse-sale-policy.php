<?php
require __DIR__.'/../app/Services/WarehouseSalePolicy.php';
use App\Services\WarehouseSalePolicy as P;
$n=0;
function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $fn,string $name):void{try{$fn();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
check(P::requested(null)===null,'legacy route absent');
check(P::requested('12')===12,'canonical ID');
foreach([0,-1,true,1.1,'01','1e3','99999999999999999999999'] as $v)reject(fn()=>P::requested($v),'invalid ID '.json_encode($v));
check(P::sale(null,false,true,false)===null,'legacy flag off');
check(P::sale(5,true,true,true)===5,'tracked explicit route');
check(P::sale(5,true,false,false)===5,'nonstock service');
reject(fn()=>P::sale(5,false,true,true),'disabled route');
reject(fn()=>P::sale(5,true,true,false),'unallocated stock');
$r=['source_id'=>5,'destination_id'=>null,'kind'=>'aggregate','sale_quantity'=>-3,'quantity'=>3];
check(P::reversal([$r],3,5)===5,'original explicit source');
check(P::reversal([$r],3,null)===5,'original legacy source');
reject(fn()=>P::reversal([],3,5),'missing evidence');
reject(fn()=>P::reversal([$r,$r],3,5),'duplicate evidence');
reject(fn()=>P::reversal([$r],2,5),'wrong quantity');
reject(fn()=>P::reversal([$r],3,6),'wrong route');
reject(fn()=>P::reversal([array_replace($r,['destination_id'=>6])],3,5),'transfer is not sale');
reject(fn()=>P::reversal([array_replace($r,['sale_quantity'=>3])],3,5),'wrong sign');
for($i=1;$i<=2000;$i++){ $loc=$i%73+1; $qty=$i%999+1; $r=['source_id'=>$loc,'destination_id'=>null,'kind'=>'aggregate','sale_quantity'=>-$qty,'quantity'=>$qty];if(P::sale($loc,true,true,true)!==$loc||P::reversal([$r],$qty,$loc)!==$loc)throw new RuntimeException('round trip'); }
check(true,'2000 deterministic routing reversals');echo "$n checks passed\n";
