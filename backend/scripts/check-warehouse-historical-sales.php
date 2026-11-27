<?php
require __DIR__.'/../app/Services/WarehouseOpeningPolicy.php';require __DIR__.'/../app/Services/WarehouseHistoricalSalePolicy.php';
use App\Services\WarehouseHistoricalSalePolicy as P;
$n=0;function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
function row(int $id,int $before,int $delta,string $type,?int $order=null):array{return ['id'=>$id,'before'=>$before,'after'=>$before+$delta,'delta'=>$delta,'type'=>$type,'order_id'=>$order];}
function mapRow(int $id,int $loc):array{return ['ledger_id'=>$id,'warehouse_id'=>$loc,'document_sha256'=>str_repeat('a',64)];}
$s=[row(1,0,10,'in'),row(2,10,-3,'sale',9),row(3,7,2,'in'),row(4,9,3,'refund',9)];
$m=[mapRow(1,1),mapRow(2,1),mapRow(3,2),mapRow(4,1)];$p=[['warehouse_id'=>1,'quantity'=>10],['warehouse_id'=>2,'quantity'=>2]];
check(P::replay($s,$m,$p,12)['sales'][9]===[1,3],'original sale location retained');
reject(fn()=>P::replay($s,array_slice($m,1),$p,12),'missing mapping');
reject(fn()=>P::replay($s,array_replace($m,[3=>mapRow(4,2)]),$p,12),'wrong refund warehouse');
reject(fn()=>P::replay($s,$m,[['warehouse_id'=>1,'quantity'=>12]],12),'wrong physical allocation');
reject(fn()=>P::replay($s,array_replace($m,[1=>mapRow(2,2)]),$p,12),'negative location history');
reject(fn()=>P::replay(array_replace($s,[1=>row(2,9,-3,'sale',9)]),$m,$p,12),'broken aggregate chain');
reject(fn()=>P::replay($s,array_replace($m,[1=>['ledger_id'=>2,'warehouse_id'=>1,'document_sha256'=>'missing']]),$p,12),'document hash required');
for($i=1;$i<=1000;$i++){ $r=[row(1,0,2*$i,'in'),row(2,2*$i,-$i,'sale',9)];$x=P::replay($r,[mapRow(1,1),mapRow(2,1)],[['warehouse_id'=>1,'quantity'=>$i]],$i);if($x['sales'][9]!==[1,$i])throw new RuntimeException('Location drift');}
check(true,'1000 original sale mapping cases');echo "$n checks passed\n";
