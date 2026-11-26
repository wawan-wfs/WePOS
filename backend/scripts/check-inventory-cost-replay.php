<?php
require __DIR__.'/../app/Services/InventoryCostReplay.php';
use App\Services\InventoryCostReplay as P;
$n=0;
function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
function row(int $id,int $before,int $delta,string $kind,array $extra=[]):array{return ['id'=>$id,'before'=>$before,'delta'=>$delta,'after'=>$before+$delta,'kind'=>$kind]+$extra;}
$a=row(1,0,5,'receipt',['unit_minor'=>100]);$b=row(2,5,5,'receipt',['unit_minor'=>200]);$c=row(3,10,-6,'sale');$d=row(4,4,6,'refund',['source_id'=>3]);
$f=P::replay('fifo',[$a,$b,$c]);$w=P::replay('weighted_average',[$a,$b,$c]);
check($f['events'][3]['cost_minor']===700&&$f['value_minor']===800,'FIFO cross layer');
check($w['events'][3]['cost_minor']===900&&$w['value_minor']===600,'weighted average');
foreach(['fifo','weighted_average'] as $method){$r=P::replay($method,[$a,$b,$c,$d]);check($r['value_minor']===1500&&$r['stock']===10&&$r['events'][3]['cost_minor']===$r['events'][4]['cost_minor'],$method.' original refund');}
check(P::replay('fifo',[$a,$b,$c,$d,row(5,10,-2,'sale')])['events'][5]['cost_minor']===200,'FIFO original receipt age restored');
check(P::replay('fifo',[$a,$b,row(3,10,-2,'supplier_return',['source_id'=>2])])['value_minor']===1100,'receipt-specific FIFO supplier return');
check(P::replay('weighted_average',[$a,$b,row(3,10,-2,'supplier_return',['source_id'=>2])])['value_minor']===1200,'weighted supplier return inventory value');
reject(fn()=>P::replay('fifo',[$a,$b,$c,row(4,4,-1,'supplier_return',['source_id'=>1])]),'consumed receipt layer');
reject(fn()=>P::replay('fifo',[$b]),'unknown opening');
reject(fn()=>P::replay('fifo',[$a,row(2,5,1,'adjustment')]),'unknown adjustment');
reject(fn()=>P::replay('fifo',[row(1,0,5,'receipt')]),'unknown acquisition cost');
reject(fn()=>P::replay('fifo',[$a,$b,$c,row(4,4,5,'refund',['source_id'=>3])]),'partial refund unsupported');
reject(fn()=>P::replay('fifo',[$a,$b,$c,$d,row(5,10,6,'refund',['source_id'=>3])]),'duplicate refund');
reject(fn()=>P::replay('fifo',[$a,row(2,5,-6,'sale')]),'negative stock');
reject(fn()=>P::replay('fifo',[$a,row(2,5,1,'receipt',['unit_minor'=>P::MAX])]),'inventory overflow');
$r=P::replay('weighted_average',[row(1,0,P::MAX_QTY,'receipt',['unit_minor'=>100]),row(2,P::MAX_QTY,-1000000000,'sale')]);check($r['events'][2]['cost_minor']===100000000000,'large exact arithmetic');
for($i=1;$i<=2000;$i++){$q=$i%99+2;$x=row(1,0,$q,'receipt',['unit_minor'=>$i]);$y=row(2,$q,-1,'sale');$z=row(3,$q-1,-($q-1),'sale');foreach(['fifo','weighted_average'] as $m){$r=P::replay($m,[$x,$y,$z]);if($r['value_minor']!==0||$r['events'][2]['cost_minor']+$r['events'][3]['cost_minor']!==$q*$i)throw new RuntimeException('conservation');}}
check(true,'4000 conservation runs');echo "$n checks passed\n";
