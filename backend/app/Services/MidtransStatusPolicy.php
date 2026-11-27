<?php
namespace App\Services;

/** Verify a Core API status response, not merchant payout or bank deposit. */
final class MidtransStatusPolicy
{
    public static function verify(array $r,string $order,string $merchant,int $amount,string $secret): array
    {
        if(!preg_match('/\A[A-Za-z0-9._-]{1,80}\z/',$order)||$merchant===''||$secret===''||$amount<1||$amount>FinanceControlPolicy::MAX||
            ($r['order_id']??null)!==$order||($r['merchant_id']??null)!==$merchant||($r['status_code']??null)!=='200'||
            ($r['transaction_status']??null)!=='settlement'||(!empty($r['refunds']))||($r['currency']??null)!=='IDR'||
            (isset($r['fraud_status'])&&$r['fraud_status']!=='accept')||!is_string($r['gross_amount']??null)||AccountingPolicy::minor($r['gross_amount'])!==$amount||
            !is_string($r['transaction_id']??null)||!preg_match('/\A[A-Za-z0-9._-]{1,100}\z/',$r['transaction_id'])||
            !is_string($r['signature_key']??null)||!hash_equals(hash('sha512',$order.'200'.$r['gross_amount'].$secret),$r['signature_key']))
            throw new \InvalidArgumentException('Provider response not verified');
        $time=$r['settlement_time']??null;
        $parsed=is_string($time)?\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$time,new \DateTimeZone('Asia/Jakarta')):false;
        if(!$parsed||$parsed->format('Y-m-d H:i:s')!==$time)throw new \InvalidArgumentException('Settlement time missing');
        return ['provider_order_id'=>$order,'provider_transaction_id'=>$r['transaction_id'],'merchant_id'=>$merchant,'amount_minor'=>$amount,
            'currency'=>'IDR','transaction_status'=>'settlement','settlement_time'=>$parsed->format(DATE_ATOM)];
    }
}
