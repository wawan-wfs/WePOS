<?php
require is_file(__DIR__.'/WebOrderFingerprint.php') ? __DIR__.'/WebOrderFingerprint.php' : __DIR__.'/../app/Services/WebOrderFingerprint.php';
use App\Services\WebOrderFingerprint as F;
function check(bool $value, string $message): void {
    if (!$value) throw new RuntimeException($message);
    echo "PASS: $message\n";
}
$a = ['items'=>[['product_id'=>1,'quantity'=>2,'modifiers'=>[['modifier_option_id'=>4],['modifier_option_id'=>3]]]],'order_type'=>'takeaway'];
$h = F::hash($a);
check(strlen($h)===64 && ctype_xdigit($h), 'SHA256 shape');
$b = ['order_type'=>'takeaway','items'=>[['quantity'=>'2','product_id'=>'1','modifiers'=>[['modifier_option_id'=>'3'],['modifier_option_id'=>'4']], 'price'=>1,'discount_amount'=>'0.00']],'discount_amount'=>0.0,'table_number'=>'ignored'];
check(F::hash($b)===$h, 'canonical numeric types, modifier order, ignored client price/table');
foreach (['customer_id'=>8,'discount_id'=>4,'discount_amount'=>100,'notes'=>'note','order_type'=>'delivery'] as $k=>$v) {
    check(F::hash(array_replace($a,[$k=>$v]))!==$h, "changed $k");
}
foreach (['product_id'=>2,'quantity'=>3,'variant_id'=>2,'discount_amount'=>1,'notes'=>'note','modifiers'=>[['modifier_option_id'=>3]]] as $k=>$v) {
    $b=$a; $b['items'][0][$k]=$v;
    check(F::hash($b)!==$h, "changed line $k");
}
$b=$a; $b['order_type']='dine_in'; $b['table_number']='A'; $c=$b; $c['table_number']='B';
check(F::hash($b)!==F::hash($c),'dine-in table bound');
$b=$a; $b['items'][]=['product_id'=>2,'quantity'=>1]; $c=$b; $c['items']=array_reverse($b['items']);
check(F::hash($b)!==F::hash($c),'line order bound');
foreach ([-1, INF, 'bad'] as $bad) {
    $b=$a; $b['discount_amount']=$bad; $rejected=false;
    try { F::hash($b); } catch (InvalidArgumentException) { $rejected=true; }
    check($rejected, 'reject invalid discount '.var_export($bad,true));
}
