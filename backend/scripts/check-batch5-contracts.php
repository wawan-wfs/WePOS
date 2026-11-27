<?php
require __DIR__.'/../app/Services/PurchaseAmounts.php';
require __DIR__.'/../app/Services/StockArithmetic.php';
require __DIR__.'/../app/Services/VariantOpeningPlan.php';
use App\Services\PurchaseAmounts as Amount;
use App\Services\VariantOpeningPlan as Plan;
function verify(bool $ok,string $name): void {
    if(!$ok)throw new RuntimeException($name);
    echo "PASS: $name\n";
}
function rejects(callable $fn,string $name): void {
    $ok=false;try{$fn();}catch(InvalidArgumentException){$ok=true;}verify($ok,$name);
}
foreach(['0'=>0,'0.01'=>1,'0.10'=>10,'1.2'=>120,'999999999.99'=>99999999999] as $input=>$expected)
    verify(Amount::minor($input)===$expected,'exact minor units '.$input);
foreach(['1e3','-1','1.001','NaN','1000000000','1,000',INF,null,true] as $i=>$bad)
    rejects(fn()=>Amount::minor($bad),'reject price '.$i);
$rows=[['product_id'=>2,'variant_id'=>9,'quantity'=>3,'unit_price'=>'0.10'],['product_id'=>2,'variant_id'=>8,'quantity'=>2,'unit_price'=>'1.25'],['product_id'=>1,'quantity'=>1,'unit_price'=>'0.01']];
$priced=Amount::lines($rows);
verify($priced['total']==='2.81','exact total');
verify(array_column($priced['items'],'variant_id')===[null,8,9],'deterministic line ordering');
verify(Amount::lines(array_reverse($rows))===$priced,'reordered lines same totals');
rejects(fn()=>Amount::lines([$rows[0],$rows[0]]),'duplicate variant rejected');
rejects(fn()=>Amount::lines([]),'empty purchase rejected');
rejects(fn()=>Amount::lines([['product_id'=>1,'quantity'=>1000000,'unit_price'=>'999999999.99']]),'line overflow rejected');
rejects(fn()=>Amount::lines([['product_id'=>1,'quantity'=>10000,'unit_price'=>'999999999'],['product_id'=>2,'quantity'=>10000,'unit_price'=>'999999999']]),'total overflow rejected');
$allocation=[['variant_id'=>8,'quantity'=>2],['variant_id'=>3,'quantity'=>5],['variant_id'=>9,'quantity'=>0]];
verify(Plan::validate(7,[3,8,9],$allocation)===[3=>5,8=>2,9=>0],'balanced allocation');
verify(Plan::validate(7,[9,8,3],array_reverse($allocation))===[3=>5,8=>2,9=>0],'allocation deterministic');
foreach([[8,[3,8,9],$allocation],[7,[3,8],$allocation],[7,[3,8,9],[...array_slice($allocation,0,2),['variant_id'=>8,'quantity'=>0]]],[7,[3,8,9],[...array_slice($allocation,0,2),['variant_id'=>10,'quantity'=>0]]],[7,[3,8,9],[...array_slice($allocation,0,2),['variant_id'=>9,'quantity'=>-1]]]] as $i=>$bad)
    rejects(fn()=>Plan::validate(...$bad),'reject opening allocation '.$i);
$ledger=[['id'=>1,'quantity_before'=>0,'quantity'=>10,'quantity_after'=>10,'type'=>'in'],['id'=>4,'quantity_before'=>10,'quantity'=>-3,'quantity_after'=>7,'type'=>'opname']];
$hash=Plan::ledgerHash($ledger,7);
verify(strlen($hash)===64&&ctype_xdigit($hash),'ledger digest');
verify(Plan::ledgerHash($ledger,7)===$hash,'stable ledger digest');
rejects(fn()=>Plan::ledgerHash($ledger,8),'ledger terminal mismatch');
rejects(fn()=>Plan::ledgerHash(array_reverse($ledger),7),'ledger ordering mismatch');
foreach(['quantity_before'=>9,'quantity_after'=>8,'quantity'=>-2,'variant_id'=>1,'type'=>'sale','id'=>1] as $k=>$v){
    $bad=$ledger;$bad[1][$k]=$v;rejects(fn()=>Plan::ledgerHash($bad,7),'reject ledger change '.$k);
}
