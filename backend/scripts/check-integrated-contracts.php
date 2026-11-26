<?php
foreach(['StockArithmetic','PurchaseReceiptPlan','WarehouseStockMath','ServerScopePolicy'] as $name)require __DIR__.'/../app/Services/'.$name.'.php';
use App\Services\PurchaseReceiptPlan as Receipt;
use App\Services\WarehouseStockMath as Stock;
use App\Services\ServerScopePolicy as Scope;
use App\Services\StockArithmetic;
function check(bool $ok,string $label): void{if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";}
function rejects(callable $fn,string $label): void{$ok=false;try{$fn();}catch(InvalidArgumentException){$ok=true;}check($ok,$label);}
$current=[['id'=>3,'quantity'=>5,'received_quantity'=>1],['id'=>9,'quantity'=>4,'received_quantity'=>0]];
$a=['item_id'=>3,'quantity'=>2,'expected_received'=>1];$b=['item_id'=>9,'quantity'=>4,'expected_received'=>0];
$p=Receipt::plan($current,[$a]);
check($p['status']==='partial'&&$p['received_units']===2&&$p['remaining_units']===6,'partial receipt remains open');
check($p['lines'][0]===['item_id'=>3,'quantity'=>2,'before'=>1,'after'=>3],'receipt before and after evidence');
check(Receipt::plan($current,[$a,$b])===Receipt::plan($current,[$b,$a]),'receipt input ordering canonical');
$complete=Receipt::plan($current,[array_replace($a,['quantity'=>4]),$b]);
check($complete['status']==='received'&&$complete['remaining_units']===0,'all units received');
foreach([[],[$a,$a],[array_replace($a,['item_id'=>99])],[array_replace($a,['expected_received'=>0])],[array_replace($a,['quantity'=>5])],[array_replace($a,['quantity'=>0])],[array_replace($a,['quantity'=>-1])],[array_replace($a,['quantity'=>'1.5'])]] as $i=>$bad)rejects(fn()=>Receipt::plan($current,$bad),'reject receipt request '.$i);
foreach([[array_replace($current[0],['received_quantity'=>6])],[array_replace($current[0],['received_quantity'=>-1])],[$current[0],$current[0]],[],[array_replace($current[0],['quantity'=>0])]] as $i=>$bad)rejects(fn()=>Receipt::plan($bad,[$a]),'reject corrupt PO snapshot '.$i);
check(Stock::change(7,3,2)===['quantity'=>10,'revision'=>3],'location inbound');
check(Stock::change(10,-10,3)===['quantity'=>0,'revision'=>4],'location outbound');
$t=Stock::transfer(10,2,4,1,8);check($t===['source'=>['quantity'=>6,'revision'=>2],'destination'=>['quantity'=>6,'revision'=>9]],'transfer balance and revisions');
check($t['source']['quantity']+$t['destination']['quantity']===12,'transfer conserves aggregate');
foreach([[0,1,1],[2,-3,1],[StockArithmetic::MAX,1,0],[-1,1,0],[2,0,0],[2,1,-1],[2,1,PHP_INT_MAX]] as $i=>$args){if($i===0){check(Stock::change(...$args)['quantity']===1,'zero stock receiving');continue;}rejects(fn()=>Stock::change(...$args),'reject invalid location change '.$i);}
foreach([[1,2,2,0,0],[1,2,0,0,0],[1,2,-1,0,0],[StockArithmetic::MAX,1,1,0,0],[-1,2,1,0,0],[1,2,1,PHP_INT_MAX,0]] as $i=>$args)rejects(fn()=>Stock::transfer(...$args),'reject invalid transfer '.$i);
mt_srand(20261126);
for($i=0;$i<1000;$i++){$from=mt_rand(1,1000000);$to=mt_rand(0,1000000);$n=mt_rand(1,$from);$r=Stock::transfer($from,$to,$n,0,0);if($r['source']['quantity']+$r['destination']['quantity']!==$from+$to||$r['source']['quantity']<0)throw new RuntimeException('Conservation failure');}
check(true,'1000 seeded transfer conservation cases');
check(Scope::singleStore(true,1,[1]),'single tenant legacy allowed');
foreach([[false,1,[1]],[true,0,[0]],[true,1,[]],[true,2,[1]],[true,1,[1,2]],[true,1,[2,1]]] as $i=>$args)check(!Scope::singleStore(...$args),'deny global scope '.$i);
