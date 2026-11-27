<?php
require __DIR__.'/../app/Services/PurchaseAmounts.php';
require __DIR__.'/../app/Services/SupplierReturnPlan.php';
use App\Services\SupplierReturnPlan as Plan;
$r=[['item_id'=>1,'ledger_id'=>8,'product_id'=>10,'variant_id'=>null,'quantity'=>7,'unit_cost'=>'10.25'],
    ['item_id'=>2,'ledger_id'=>9,'product_id'=>11,'variant_id'=>3,'quantity'=>4,'unit_cost'=>'2.30']];
$line=fn($id,$q,$e=0)=>['item_id'=>$id,'quantity'=>$q,'expected_returned'=>$e];
$n=0;
$check=function($condition,$name)use(&$n){if(!$condition)throw new RuntimeException($name);echo "PASS $name\n";$n++;};
$reject=function($fn,$name)use($check){try{$fn();}catch(InvalidArgumentException){$check(true,$name);return;}throw new RuntimeException($name);};
$p=Plan::plan($r,[1=>2],[$line(2,2),$line(1,3,2)]);
$check($p['reference_value']==='35.35'&&$p['lines'][0]['item_id']===1&&!$p['settlement_recorded'],'exact value and deterministic order');
$check($p['lines'][1]['variant_id']===3&&$p['lines'][0]['returned_after']===5,'variant and cumulative count');
$reject(fn()=>Plan::plan($r,[1=>2],[$line(1,1)]),'stale expected count');
$reject(fn()=>Plan::plan($r,[1=>2],[$line(1,6,2)]),'over-return');
$reject(fn()=>Plan::plan($r,[],[$line(1,1),$line(1,2)]),'duplicate request');
$reject(fn()=>Plan::plan($r,[],[$line(9,1)]),'unknown receipt line');
$reject(fn()=>Plan::plan($r,[9=>1],[$line(1,1)]),'unknown history');
$reject(fn()=>Plan::plan($r,[1=>8],[$line(1,1,8)]),'corrupt history');
$reject(fn()=>Plan::plan([$r[0],$r[0]],[],[$line(1,1)]),'duplicate receipt evidence');
$reject(fn()=>Plan::plan($r,[],[$line(1,true)]),'boolean quantity');
$reject(fn()=>Plan::plan($r,[],[$line(1,1.5)]),'fractional quantity');
$reject(fn()=>Plan::plan($r,[],[$line(1,0)]),'zero quantity');
$reject(fn()=>Plan::plan([array_replace($r[0],['quantity'=>2147483647,'unit_cost'=>'999999999.99'])],[],[$line(1,2147483647)]),'value overflow');
$check(Plan::plan($r,[1=>6],[$line(1,1,6)])['lines'][0]['returned_after']===7,'exact receipt boundary');
mt_srand(20261126);
for($i=0;$i<1000;$i++){$received=mt_rand(1,10000);$before=mt_rand(0,$received-1);$q=mt_rand(1,$received-$before);$p=Plan::plan([array_replace($r[0],['quantity'=>$received])],[1=>$before],[$line(1,$q,$before)]);if($p['lines'][0]['returned_after']!==$before+$q||$p['reference_value']!==sprintf('%d.%02d',intdiv($q*1025,100),$q*1025%100))throw new RuntimeException('property');}
$check(true,'1000 deterministic conservation and money cases');
echo "$n checks passed\n";
