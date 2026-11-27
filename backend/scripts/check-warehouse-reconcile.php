<?php
require __DIR__.'/../app/Services/WarehouseReconcilePolicy.php';use App\Services\WarehouseReconcilePolicy as P;
$n=0;function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
function movement(int $id,string $kind,int $q,?int $ref,?array $from,?array $to):array{return ['id'=>$id,'variant_key'=>0,'quantity'=>$q,'kind'=>$kind,'stock_ledger_id'=>$ref,'source_id'=>$from[0]??null,'source_before'=>$from[1]??null,'source_after'=>$from[2]??null,'source_revision'=>$from[3]??null,'destination_id'=>$to[0]??null,'destination_before'=>$to[1]??null,'destination_after'=>$to[2]??null,'destination_revision'=>$to[3]??null];}
$a=movement(1,'aggregate',10,1,null,[1,0,10,1]);$b=movement(2,'transfer',4,null,[1,10,6,2],[2,0,4,1]);$c=movement(3,'aggregate',2,2,[2,4,2,2],null);
$ledger=[1=>['variant_key'=>0,'quantity'=>10],2=>['variant_key'=>0,'quantity'=>-2]];$balances=[['variant_key'=>0,'warehouse_id'=>1,'quantity'=>6,'revision'=>2],['variant_key'=>0,'warehouse_id'=>2,'quantity'=>2,'revision'=>2]];
check(P::replay([$a,$b,$c],$ledger,$balances,[0=>8],0)['linked_ledger_count']===2,'receipt transfer sale chain');
reject(fn()=>P::replay([$a,$b],$ledger,$balances,[0=>8],0),'missing sale evidence');
reject(fn()=>P::replay([$a,$b,array_replace($c,['source_revision'=>3])],$ledger,$balances,[0=>8],0),'revision gap');
reject(fn()=>P::replay([$a,$b,array_replace($c,['stock_ledger_id'=>1])],$ledger,$balances,[0=>8],0),'duplicate link');
reject(fn()=>P::replay([$a,$b,array_replace($c,['variant_key'=>9])],$ledger,$balances,[0=>8],0),'foreign variant');
reject(fn()=>P::replay([$a,$b,$c],$ledger,[array_replace($balances[0],['quantity'=>5]),$balances[1]],[0=>8],0),'stored quantity mismatch');
reject(fn()=>P::replay([$a,$b,$c],$ledger,$balances,[0=>9],0),'aggregate mismatch');
$open=movement(1,'opening',10,null,null,[1,0,10,1]);$sale=movement(2,'aggregate',2,2,[1,10,8,2],null);
check(P::replay([$open,$sale],$ledger,[['variant_key'=>0,'warehouse_id'=>1,'quantity'=>8,'revision'=>2]],[0=>8],1)['preopening_ledger_count']===1,'prior ledger explicitly unlocated');
reject(fn()=>P::replay([$open,$sale],$ledger,[],[0=>8],0),'unapproved opening');
for($i=1;$i<=1000;$i++){ $m=movement(1,'aggregate',$i,1,null,[1,0,$i,1]);$r=P::replay([$m],[1=>['variant_key'=>0,'quantity'=>$i]],[['variant_key'=>0,'warehouse_id'=>1,'quantity'=>$i,'revision'=>1]],[0=>$i],0);if($r['movement_count']!==1)throw new RuntimeException('Replay');}
check(true,'1000 movement chains');echo "$n checks passed\n";
