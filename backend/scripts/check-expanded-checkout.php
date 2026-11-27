<?php
require __DIR__.'/../app/Services/ExpandedCheckoutIntent.php';
use App\Services\ExpandedCheckoutIntent as Intent;
function verify(bool $condition,string $label): void {
    if (!$condition) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
$a=['contract_version'=>2,'epoch'=>'f0cc6a44-1273-4ae3-8caa-d92ac815b20a','request_key'=>'F0CC6A44-1273-4AE3-8CAA-D92AC815B20B','shift_id'=>1,'items'=>[['product_id'=>1,'variant_id'=>2,'quantity'=>3,'modifiers'=>[['modifier_option_id'=>5],['modifier_option_id'=>4]]]],'order_type'=>'takeaway','expected_total'=>12000,'cash_tendered'=>15000];
$hash=fn($d)=>hash('sha256',json_encode(Intent::normalize($d),JSON_THROW_ON_ERROR));
$h=$hash($a);
$b=$a;$b['items'][0]['modifiers']=array_reverse($b['items'][0]['modifiers']);$b['items'][0]['quantity']='3';$b['request_key']=strtolower($b['request_key']);
verify($hash($b)===$h,'canonical modifier ordering and numeric types');
foreach(['shift_id'=>2,'epoch'=>'different','customer_id'=>4,'order_type'=>'delivery','discount_id'=>8,'discount_amount'=>100,'notes'=>'note','expected_total'=>13000,'cash_tendered'=>16000] as $k=>$v){verify($hash(array_replace($a,[$k=>$v]))!==$h,'bind '.$k);}
foreach(['product_id'=>5,'variant_id'=>6,'quantity'=>2,'notes'=>'line note','modifiers'=>[['modifier_option_id'=>4]]] as $k=>$v){$b=$a;$b['items'][0][$k]=$v;verify($hash($b)!==$h,'bind line '.$k);}
$b=array_replace($a,['order_type'=>'dine_in','table_number'=>'A']);$c=array_replace($b,['table_number'=>'B']);verify($hash($b)!==$hash($c),'bind table');
$b=$a;$b['items'][]=['product_id'=>2,'quantity'=>1];$c=$b;$c['items']=array_reverse($c['items']);verify($hash($b)!==$hash($c),'bind line sequence');
foreach([['contract_version'=>1],['order_type'=>'bad'],['order_type'=>'dine_in'],['table_number'=>'A'],['discount_id'=>1,'discount_amount'=>1],['discount_amount'=>-1]] as $i=>$override){$ok=false;try{$hash(array_replace($a,$override));}catch(InvalidArgumentException){$ok=true;}verify($ok,'reject invalid combination '.$i);}
$b=$a;$b['items'][0]['modifiers'][]=['modifier_option_id'=>4];$ok=false;try{$hash($b);}catch(InvalidArgumentException){$ok=true;}verify($ok,'reject duplicate modifier');
