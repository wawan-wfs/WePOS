<?php
require __DIR__.'/../app/Services/WarehouseVariantOpeningPolicy.php';
use App\Services\WarehouseVariantOpeningPolicy as P;
$n=0;
function check(bool $v,string $name):void{global $n;if(!$v)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
$a=['id'=>1,'variant'=>1,'delta'=>5,'before'=>0,'after'=>5,'type'=>'in','reference'=>null,'variant_before'=>0,'variant_after'=>5,'revision'=>1];
$b=['id'=>2,'variant'=>2,'delta'=>3,'before'=>5,'after'=>8,'type'=>'in','reference'=>null,'variant_before'=>0,'variant_after'=>3,'revision'=>1];
$c=['id'=>3,'variant'=>1,'delta'=>-2,'before'=>8,'after'=>6,'type'=>'out','reference'=>null,'variant_before'=>5,'variant_after'=>3,'revision'=>2];
$v=[1=>['quantity'=>3,'revision'=>2],2=>['quantity'=>3,'revision'=>1]];
check(strlen(P::history([$a,$b,$c],$v,6))===64,'complete variant chain');
check(strlen(P::history([array_replace($a,['type'=>'opname','reference'=>'variant_opname']),$b,$c],$v,6))===64,'actual variant opname reference');
reject(fn()=>P::history([$a,$b,$c],$v,7),'aggregate mismatch');
reject(fn()=>P::history([$a,$b,array_replace($c,['revision'=>3])],$v,6),'revision gap');
reject(fn()=>P::history([$a,$b,array_replace($c,['variant_before'=>4])],$v,6),'variant balance gap');
reject(fn()=>P::history([$a,$b,array_replace($c,['type'=>'sale','reference'=>'order'])],$v,6),'historical transaction blocked');
reject(fn()=>P::history([$b,$c],$v,6),'unknown opening');
$x=['variant_id'=>1,'warehouse_id'=>1,'quantity'=>3];$y=['variant_id'=>2,'warehouse_id'=>1,'quantity'=>3];
check(P::allocation([1=>3,2=>3],[$y,$x])===[1=>[1=>3],2=>[1=>3]],'same warehouse different variants');
reject(fn()=>P::allocation([1=>3,2=>3],[$x,$x]),'duplicate cell');
reject(fn()=>P::allocation([1=>3,2=>3],[array_replace($x,['quantity'=>2]),array_replace($y,['quantity'=>4])]),'equal aggregate wrong variant');
reject(fn()=>P::allocation([1=>3,2=>3],[$x]),'missing variant');
reject(fn()=>P::allocation([1=>3,2=>3],[$x,array_replace($y,['variant_id'=>9])]),'foreign variant');
for($i=1;$i<=1000;$i++){ $r=P::allocation([1=>$i,2=>$i+1],[['variant_id'=>1,'warehouse_id'=>1,'quantity'=>$i],['variant_id'=>2,'warehouse_id'=>2,'quantity'=>$i+1]]);if(array_sum($r[1])+array_sum($r[2])!==2*$i+1)throw new RuntimeException('conservation');}
check(true,'1000 allocation cases');echo "$n checks passed\n";
