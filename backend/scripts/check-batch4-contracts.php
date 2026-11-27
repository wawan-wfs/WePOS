<?php
require __DIR__.'/../app/Services/MasterDataRevision.php';
require __DIR__.'/../app/Services/StockArithmetic.php';
use App\Services\MasterDataRevision as Revision;
use App\Services\StockArithmetic as Stock;
function verify(bool $ok,string $name): void {
    if(!$ok)throw new RuntimeException($name);
    echo "PASS: $name\n";
}
$fields=['name'=>'Tea','price'=>'12000.00','is_active'=>true];
$hash=Revision::hash('variants',1,2,$fields);
verify(strlen($hash)===64&&ctype_xdigit($hash),'revision shape');
verify(Revision::hash('variants',1,2,array_reverse($fields,true))===$hash,'field order independent');
verify(Revision::hash('options',1,2,$fields)!==$hash,'resource bound');
verify(Revision::hash('variants',2,2,$fields)!==$hash,'tenant bound');
verify(Revision::hash('variants',1,3,$fields)!==$hash,'record bound');
foreach(['name'=>'Coffee','price'=>'12001.00','is_active'=>false] as $k=>$v)verify(Revision::hash('variants',1,2,array_replace($fields,[$k=>$v]))!==$hash,'revision binds '.$k);
verify(Stock::move(10,4,-4,2)===['aggregate'=>6,'balance'=>0,'revision'=>3],'sale exhausts only selected variant');
verify(Stock::move(6,0,4,3)===['aggregate'=>10,'balance'=>4,'revision'=>4],'refund restores exact allocation and advances revision');
verify(Stock::move(0,0,10,0)===['aggregate'=>10,'balance'=>10,'revision'=>1],'initial allocation');
verify(Stock::move(Stock::MAX-1,0,1,5)['aggregate']===Stock::MAX,'upper boundary');
foreach([[10,2,-3,1],[1,2,1,1],[-1,0,1,1],[1,-1,1,1],[1,1,0,1],[Stock::MAX,0,1,1],[10,2,1,-1],[10,2,1,PHP_INT_MAX]] as $i=>$args){
    $ok=false;try{Stock::move(...$args);}catch(InvalidArgumentException){$ok=true;}verify($ok,'reject invalid stock transition '.$i);
}
$lines=[['product_id'=>2,'variant_id'=>8,'quantity'=>1],['product_id'=>1,'variant_id'=>4,'quantity'=>3],['product_id'=>1,'variant_id'=>3,'quantity'=>2],['product_id'=>1,'variant_id'=>4,'quantity'=>2],['product_id'=>2,'quantity'=>2]];
verify(Stock::grouped($lines)===[1=>[3=>2,4=>5],2=>[0=>2,8=>1]],'grouped and deterministic lock order');
verify(Stock::grouped(array_reverse($lines))===Stock::grouped($lines),'line order independent');
foreach([[['product_id'=>0,'quantity'=>1]],[['product_id'=>1,'variant_id'=>-1,'quantity'=>1]],[['product_id'=>1,'quantity'=>0]],[['product_id'=>1,'quantity'=>Stock::MAX],['product_id'=>1,'quantity'=>1]]] as $i=>$bad){
    $ok=false;try{Stock::grouped($bad);}catch(InvalidArgumentException){$ok=true;}verify($ok,'reject invalid grouping '.$i);
}
