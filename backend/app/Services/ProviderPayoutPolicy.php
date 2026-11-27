<?php
namespace App\Services;

/** Document-attested bank receipt of an observed production collection. */
final class ProviderPayoutPolicy
{
    public static function posting(int $gross,int $net,int $fee,bool $reverse=false): array
    {
        if($gross<1||$gross>FinanceControlPolicy::MAX||$net<1||$fee<0||$net>$gross||$fee!==$gross-$net)
            throw new \InvalidArgumentException('Payout gross/net/fee mismatch');
        $lines=[['account'=>'bank','debit'=>$net,'credit'=>0],['account'=>'collection_attestation_clearing','debit'=>0,'credit'=>$gross]];
        if($fee)$lines[]=['account'=>'provider_fee_expense','debit'=>$fee,'credit'=>0];
        usort($lines,fn($a,$b)=>strcmp($a['account'],$b['account']));
        FinanceControlPolicy::trial([$lines]);return $reverse?PosCreditPolicy::reversal($lines):$lines;
    }
}
