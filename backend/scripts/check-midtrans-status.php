<?php
require __DIR__.'/../app/Services/AccountingPolicy.php';require __DIR__.'/../app/Services/FinanceControlPolicy.php';require __DIR__.'/../app/Services/MidtransStatusPolicy.php';
use App\Services\MidtransStatusPolicy as P;
$n=0;function check(bool $v,string $name):void{global $n;if(!$v)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
// Synthetic contract fixture only. No provider call or real settlement is tested.
$key='unit-test-secret-not-a-provider-key';$r=['order_id'=>'POS-123','merchant_id'=>'TEST','status_code'=>'200','transaction_status'=>'settlement','currency'=>'IDR','fraud_status'=>'accept','gross_amount'=>'100.00','transaction_id'=>'txn-123','settlement_time'=>'2026-11-27 12:00:00'];$r['signature_key']=hash('sha512','POS-123200100.00'.$key);
check(P::verify($r,'POS-123','TEST',10000,$key)['amount_minor']===10000,'signed contract fixture');
foreach(['transaction_status'=>'pending','currency'=>'USD','fraud_status'=>'challenge','merchant_id'=>'OTHER','gross_amount'=>'100.01','signature_key'=>str_repeat('0',128),'settlement_time'=>'2026-02-30 00:00:00','order_id'=>'OTHER'] as $field=>$v)reject(fn()=>P::verify(array_replace($r,[$field=>$v]),'POS-123','TEST',10000,$key),'reject '.$field);
reject(fn()=>P::verify($r,'POS-123','TEST',9999,$key),'reject mismatched source amount');reject(fn()=>P::verify($r,'POS-123','TEST',10000,'other'),'reject wrong key');
reject(fn()=>P::verify(array_replace($r,['refunds'=>[['refund_amount'=>'1.00']]]),'POS-123','TEST',10000,$key),'reject refund evidence');
echo "$n checks passed\n";
