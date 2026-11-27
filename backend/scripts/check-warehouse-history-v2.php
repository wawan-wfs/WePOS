<?php
require __DIR__.'/../app/Services/WarehouseOpeningPolicy.php';require __DIR__.'/../app/Services/WarehouseVariantOpeningPolicy.php';require __DIR__.'/../app/Services/WarehouseHistoricalTransactionPolicy.php';
use App\Services\WarehouseHistoricalTransactionPolicy as P;
$n=0;function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
function row(int $id,int $v,int $before,int $delta,int $vb,int $revision,string $kind,?int $ref=null,?int $orig=null,?int $known=null):array{return ['id'=>$id,'variant'=>$v,'before'=>$before,'after'=>$before+$delta,'delta'=>$delta,'kind'=>$kind,'reference_id'=>$ref,'original_ledger_id'=>$orig,'known_warehouse_id'=>$known,'variant_before'=>$vb,'variant_after'=>$vb+$delta,'revision'=>$revision];}
function mapping(int $id,int $w):array{return ['ledger_id'=>$id,'warehouse_id'=>$w,'document_sha256'=>str_repeat('a',64)];}
$s=[row(1,5,0,10,0,1,'receipt',11),row(2,6,10,5,0,1,'receipt',12),row(3,5,15,-3,10,2,'sale',9),row(4,5,12,-2,7,3,'supplier_return',13,1),row(5,5,10,3,5,4,'refund',9)];
$m=[mapping(1,1),mapping(2,2),mapping(3,1),mapping(4,1),mapping(5,1)];
$p=[['variant_id'=>5,'warehouse_id'=>1,'quantity'=>8],['variant_id'=>6,'warehouse_id'=>2,'quantity'=>5]];
$r=P::replay($s,$m,$p,13,true);
check($r['sales']['5:9']===[1,3]&&$r['receipts'][1]['warehouse_id']===1,'variant receipt/sale/return/refund replay');
check($r['expected']===[5=>8,6=>5],'variant aggregate conservation');
reject(fn()=>P::replay($s,array_replace($m,[3=>mapping(4,2)]),$p,13,true),'wrong return warehouse');
reject(fn()=>P::replay($s,array_replace($m,[4=>mapping(5,2)]),$p,13,true),'wrong refund warehouse');
reject(fn()=>P::replay(array_replace($s,[3=>row(4,5,12,-2,7,4,'supplier_return',13,1)]),$m,$p,13,true),'revision mismatch');
reject(fn()=>P::replay(array_replace($s,[3=>row(4,5,12,-2,7,3,'supplier_return',13,2)]),$m,$p,13,true),'wrong receipt variant');
reject(fn()=>P::replay($s,$m,array_replace($p,[0=>['variant_id'=>5,'warehouse_id'=>2,'quantity'=>8]]),13,true),'physical mismatch');
reject(fn()=>P::replay(array_replace($s,[0=>row(1,5,0,10,0,1,'receipt',11,null,2)]),$m,$p,13,true),'stored route mismatch');
for($i=1;$i<=1000;$i++){ $x=P::replay([row(1,5,0,2*$i,0,1,'receipt',11),row(2,5,2*$i,-$i,2*$i,2,'supplier_return',12,1)],[mapping(1,1),mapping(2,1)],[['variant_id'=>5,'warehouse_id'=>1,'quantity'=>$i]],$i,true);if($x['expected'][5]!==$i)throw new RuntimeException('Drift');}
check(true,'1000 variant procurement cases');echo "$n checks passed\n";
