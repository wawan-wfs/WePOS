<?php
require __DIR__.'/../app/Services/WorkspaceCsv.php';
use App\Services\WorkspaceCsv as Csv;
function verify(bool $value, string $label): void {
    if (!$value) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
foreach (['=1+1','+CMD','-1','@SUM(A1)','  =1',"\tfoo","\rfoo","\nfoo"] as $index=>$value) {
    verify(Csv::cell($value)==="'".$value,'neutralize spreadsheet input '.$index);
}
verify(Csv::cell(null)==='', 'null cell');
verify(Csv::cell(10000)==='10000','positive number');
verify(Csv::cell('Produk Indonesia')==='Produk Indonesia','normal text');
$stream=fopen('php://temp','w+');
Csv::write($stream,[['title'=>'Produk, "A"','status'=>'paid','value'=>'10000','detail'=>"a\nb",'subtitle'=>'=X']]);
rewind($stream);
verify(fgetcsv($stream,0,',','"','')===['Referensi','Status','Nilai','Keterangan','Subjudul'],'CSV header');
verify(fgetcsv($stream,0,',','"','')===['Produk, "A"','paid','10000',"a\nb","'=X"],'CSV round trip');
fclose($stream);
