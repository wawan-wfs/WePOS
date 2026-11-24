<?php
// Pure contract smoke check. No application bootstrap, network or database.
require __DIR__.'/../app/Services/MobileCheckout.php';
$class = new ReflectionClass(App\Services\MobileCheckout::class);
$object = $class->newInstanceWithoutConstructor();
$normalize = $class->getMethod('normalize');
$totals = $class->getMethod('totals');
function verify(bool $ok, string $name): void {
    if (!$ok) throw new RuntimeException($name);
    echo "PASS: $name\n";
}
$p = ['request_key'=>'ABCDEFAB-1234-4ABC-8ABC-ABCDEFABCDEF','shift_id'=>4,'items'=>[['product_id'=>9,'quantity'=>1],['product_id'=>3,'quantity'=>2]],'expected_total'=>15000,'cash_tendered'=>20000];
$a = $normalize->invoke($object, $p);
$q = ['cash_tendered'=>'20000','expected_total'=>'15000','items'=>[['quantity'=>'2','product_id'=>'3'],['quantity'=>'1','product_id'=>'9']],'shift_id'=>'4','request_key'=>strtolower($p['request_key']),'discount_amount'=>0,'customer_id'=>null];
$b = $normalize->invoke($object, $q);
verify($a===$b,'normalizes order of items, field order, integer strings and UUID case');
verify($a['customer_id']===null && $a['discount_amount']===0,'defaults optional fields consistently');
foreach(['cash_tendered'=>25000,'shift_id'=>5,'expected_total'=>14000,'discount_amount'=>1000,'customer_id'=>7] as $k=>$v){
    $modified = array_replace($p,[$k=>$v]);
    verify(hash('sha256',json_encode($normalize->invoke($object,$modified)))!==hash('sha256',json_encode($a)),"changed $k changes payload hash");
}
verify($totals->invoke($object,['subtotal'=>20000.0,'discount_amount'=>1000.0,'tax_amount'=>1900.0,'service_charge'=>0.0,'total'=>20900.0])===['subtotal'=>20000,'discount_amount'=>1000,'tax_amount'=>1900,'service_charge'=>0,'total'=>20900],'quote totals serialize as integer rupiah');
