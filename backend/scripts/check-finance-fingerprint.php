<?php
require __DIR__.'/../app/Services/FinanceRequestFingerprint.php';
use App\Services\FinanceRequestFingerprint as P;
$n=0;function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
$b=['kind'=>'supplier_credit','subject_id'=>12,'variant_key'=>0,'document_ref'=>'DOC','document_sha256'=>str_repeat('a',64),'amount_minor'=>100,'reason'=>'Reviewed'];
check(P::hash($b)===hash('sha256',json_encode($b)),'legacy fingerprint stable');
check(P::hash($b+['invoice_lines'=>null,'credit_allocations'=>null,'credit_shift_id'=>null])===P::hash($b),'nullable migration columns stable');
$c=array_replace($b,['kind'=>'pos_credit_issue'])+['source_digest'=>str_repeat('b',64),'due_date'=>'2026-12-01','credit_shift_id'=>2,'credit_cash_minor'=>25];
check(P::hash($c)===hash('sha256',json_encode($c)),'mixed issue canonical');
check(P::hash($c)!==P::hash(array_replace($c,['credit_shift_id'=>3])),'shift tamper detected');
check(P::hash($c)!==P::hash(array_replace($c,['credit_cash_minor'=>26])),'cash tamper detected');
$h=array_replace($b,['kind'=>'warehouse_history_open','amount_minor'=>0])+['warehouse_mapping'=>'[1]','warehouse_physical'=>'[2]','warehouse_default_id'=>1,'source_digest'=>str_repeat('c',64)];
check(P::hash($h)===hash('sha256',json_encode($h)),'historical mapping fingerprint');
check(P::hash($h)!==P::hash(array_replace($h,['warehouse_mapping'=>'[3]'])),'location tamper detected');
$e=array_replace($b,['kind'=>'supplier_expense_credit'])+['tax_minor'=>40,'freight_minor'=>60];
check(P::hash($e)===hash('sha256',json_encode($e)),'invoice adjustment fingerprint');
check(P::hash($e)!==P::hash(array_replace($e,['tax_minor'=>41,'freight_minor'=>59])),'expense component tamper detected');
$provider=array_replace($b,['kind'=>'pos_credit_collection'])+['provider_order_ref'=>'Case-sensitive-123'];
check(P::hash($provider)!==P::hash(array_replace($provider,['provider_order_ref'=>'CASE-SENSITIVE-123'])),'provider case binding');
echo "$n checks passed\n";
