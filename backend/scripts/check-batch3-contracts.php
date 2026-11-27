<?php
require __DIR__.'/../app/Services/CatalogRevision.php';
require __DIR__.'/../app/Services/MobileOperationIntent.php';
require __DIR__.'/../app/Services/ReceiptText.php';
use App\Services\CatalogRevision as Revision;
use App\Services\MobileOperationIntent as Intent;
use App\Services\ReceiptText as Receipt;
function verify(bool $ok,string $name): void {
    if (!$ok) throw new RuntimeException($name);
    echo "PASS: $name\n";
}
$p=['id'=>1,'store_id'=>2,'name'=>'Coffee','sku'=>'CF','barcode'=>null,'category_id'=>3,'price'=>'10000.00','unit'=>'pcs','is_active'=>true,'low_stock_threshold'=>10];
$h=Revision::fingerprint($p);
verify(strlen($h)===64 && ctype_xdigit($h),'catalog revision shape');
verify(Revision::fingerprint(array_reverse($p,true))===$h,'catalog field order irrelevant');
verify(Revision::fingerprint(array_replace($p,['price'=>10000,'id'=>'1','store_id'=>'2','category_id'=>'3','is_active'=>1]))===$h,'canonical database types');
verify(Revision::fingerprint($p+['stock_quantity'=>5,'updated_at'=>'new'])===$h,'stock excluded from edit revision');
foreach (['id'=>9,'store_id'=>5,'name'=>'Tea','sku'=>'T','barcode'=>'123','category_id'=>null,'price'=>'10000.01','unit'=>'box','is_active'=>false,'low_stock_threshold'=>11] as $key=>$value) {
    verify(Revision::fingerprint(array_replace($p,[$key=>$value]))!==$h,'revision binds '.$key);
}
$a=['items'=>[['product_id'=>1,'expected_stock'=>10,'actual_stock'=>9],['product_id'=>2,'expected_stock'=>8,'actual_stock'=>7]],'reason'=>'count'];
$hash=fn($input,$operation='stock_count',$epoch='epoch1')=>Intent::hash($operation,$epoch,$input);
$h=$hash($a);
$b=['reason'=>'count','items'=>[array_reverse($a['items'][0],true),array_reverse($a['items'][1],true)]];
verify($hash($b)===$h,'operation canonical nested map');
verify($hash($a,'cash_refund')!==$h,'operation name bound');
verify($hash($a,'stock_count','epoch2')!==$h,'operation epoch bound');
$b=$a;$b['items']=array_reverse($b['items']);verify($hash($b)!==$h,'operation line ordering bound');
foreach(['product_id'=>5,'expected_stock'=>11,'actual_stock'=>3] as $key=>$value){$b=$a;$b['items'][0][$key]=$value;verify($hash($b)!==$h,'operation binds '.$key);}
verify($hash(array_replace($a,['reason'=>'other']))!==$h,'operation reason bound');
verify($hash(['amount'=>100])!==$hash(['amount'=>'100']),'operation type changes fail closed');
$order=['number'=>'ORD-1','status'=>'completed','payment_status'=>'paid','created_at'=>'2026-11-25T10:00:00Z','currency'=>'IDR','subtotal'=>20000,'discount'=>1000,'tax'=>1900,'service'=>0,'total'=>20900,'items'=>[['name'=>"Coffee\x1b\x1d\nfake",'quantity'=>2,'subtotal'=>20000,'modifiers'=>[['name'=>'Milk','price'=>500]]]],'payments'=>[['method'=>'cash','amount'=>20900]],'refunds'=>[]];
foreach([32,48] as $width){
    $s=Receipt::render($order,'Store',$width);
    verify(max(array_map('strlen',explode("\n",$s)))<=$width,'receipt line width '.$width);
    verify(preg_match('/[^\x20-\x7e\n]/',$s)===0,'receipt printable characters '.$width);
    verify(str_contains($s,'SALINAN CATATAN INTERNAL')&&str_contains($s,'Bukan bukti settlement bank.'),'receipt labels '.$width);
    verify(str_contains($s,'20,900.00'),'receipt authoritative total '.$width);
}
$refund=array_replace($order,['status'=>'cancelled','payment_status'=>'refunded','refunds'=>[['status'=>'approved','amount'=>20900]]]);
$s=Receipt::render($refund,'Store',48);
verify(str_contains($s,'cancelled / refunded')&&str_contains($s,'Refund approved'),'receipt current refund status');
verify(Receipt::clean("A\x1b\x1d\r\nB")==='A????B','receipt control replacement');
foreach([fn()=>Receipt::render($order,'Store',40),fn()=>Receipt::render(array_replace($order,['total'=>INF]),'Store'),fn()=>Receipt::render($order,str_repeat('X',65000))] as $i=>$fn){$ok=false;try{$fn();}catch(InvalidArgumentException){$ok=true;}verify($ok,'receipt rejects unsafe input '.$i);}
