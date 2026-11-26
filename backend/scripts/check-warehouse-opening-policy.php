<?php
require __DIR__.'/../app/Services/WarehouseOpeningPolicy.php';
use App\Services\WarehouseOpeningPolicy as P;
$n=0;
function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $fn,string $name):void{try{$fn();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
$a=['id'=>1,'before'=>0,'delta'=>10,'after'=>10,'type'=>'in','reference'=>null,'variant'=>null];
$b=['id'=>2,'before'=>10,'delta'=>-3,'after'=>7,'type'=>'out','reference'=>null,'variant'=>null];
check(strlen(P::history([$a,$b],7))===64,'continuous history');
reject(fn()=>P::history([$b],7),'unknown opening');
reject(fn()=>P::history([$a,$b],8),'aggregate mismatch');
reject(fn()=>P::history([$a,array_replace($b,['reference'=>'order'])],7),'legacy order reference');
reject(fn()=>P::history([$a,array_replace($b,['type'=>'sale'])],7),'legacy sale');
reject(fn()=>P::history([$a,array_replace($b,['id'=>1])],7),'duplicate ledger');
check(P::allocation(7,4,[['warehouse_id'=>5,'quantity'=>3],['warehouse_id'=>4,'quantity'=>4]])===[4=>4,5=>3],'split allocation');
reject(fn()=>P::allocation(7,4,[['warehouse_id'=>4,'quantity'=>6]]),'underallocation');
reject(fn()=>P::allocation(7,4,[['warehouse_id'=>4,'quantity'=>8]]),'overallocation');
reject(fn()=>P::allocation(7,4,[['warehouse_id'=>4,'quantity'=>3],['warehouse_id'=>4,'quantity'=>4]]),'duplicate warehouse');
for($i=2;$i<=1001;$i++){if(array_sum(P::allocation($i,1,[['warehouse_id'=>1,'quantity'=>1],['warehouse_id'=>2,'quantity'=>$i-1]]))!==$i)throw new RuntimeException('property');}
check(true,'1000 conservation cases');echo "$n checks passed\n";
