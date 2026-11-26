<?php
require __DIR__.'/../app/Services/PurchaseAmounts.php';
require __DIR__.'/../app/Services/ProcurementReferenceTotals.php';
use App\Services\ProcurementReferenceTotals as T;
$n=0;
function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
$a=['reference_type'=>'purchase_receipt_batch','type'=>'in','quantity'=>3,'unit_cost'=>'10.25','receipt_id'=>1];
$b=['reference_type'=>'supplier_return_batch','type'=>'out','quantity'=>-2,'unit_cost'=>'10.25','return_id'=>2,'return_state'=>'approved'];
$r=T::summarize([$a,$b]);check($r['complete']&&$r['receipt_value']==='30.75'&&$r['return_value']==='20.50','separate exact references');
check(T::summarize([])['receipt_value']==='0.00','empty observed scope');
foreach([['unit_cost'=>null],['unit_cost'=>'bad'],['receipt_id'=>null],['quantity'=>0],['quantity'=>-1],['type'=>'sale'],['quantity'=>2147483647,'unit_cost'=>'999999999.99']] as $i=>$bad){$r=T::summarize([array_replace($a,$bad),$b]);check(!$r['complete']&&$r['invalid_rows']===1&&$r['return_value']==='20.50','invalid evidence '.$i);}
check(T::summarize([array_replace($b,['return_state'=>'pending'])])['invalid_rows']===1,'pending return not posted');
check(T::summarize(array_fill(0,10001,$a))['limit_exceeded'],'bounded scan refuses truncated total');
$r=T::summarize(array_fill(0,10000,$a));check($r['complete']&&$r['receipt_value']==='307500.00','10000 exact observed movements');
echo "$n checks passed\n";
