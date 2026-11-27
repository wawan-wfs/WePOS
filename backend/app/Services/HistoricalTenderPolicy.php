<?php
namespace App\Services;

/** Exact stored net tender and change; no inferred historical payments. */
final class HistoricalTenderPolicy
{
    public static function plan(string $total,string $tax,string $service,string $paid,string $change,string $status,string $paymentStatus,array $payments,array $refunds): array
    {
        $t=AccountingPolicy::minor($total);$p=AccountingPolicy::minor($paid);$c=AccountingPolicy::minor($change);
        if($t<1||$p<$c||$p-$c!==$t||!$payments||count($payments)>100||count($refunds)>1)throw new \InvalidArgumentException('Historical total mismatch');
        $net=0;$tender=0;$cashChange=0;$rows=[];$ids=[];
        foreach($payments as $r){
            $id=$r['id'];$a=AccountingPolicy::minor($r['amount']);$b=AccountingPolicy::minor($r['tendered_amount']);
            if(!is_int($id)||$id<1||isset($ids[$id])||$a<1||$b<$a||($r['method']!=='cash'&&$a!==$b)||$a>AccountingPolicy::MAX-$net||$b>AccountingPolicy::MAX-$tender)throw new \InvalidArgumentException('Historical tender mismatch');
            $ids[$id]=true;$net+=$a;$tender+=$b;if($r['method']==='cash')$cashChange+=$b-$a;
            $rows[]=['method'=>$r['method'],'amount'=>$r['amount']];
        }
        if($net!==$t||$tender!==$p||$cashChange!==$c)throw new \InvalidArgumentException('Tender conservation');
        if($paymentStatus==='paid'){
            if($status!=='completed'||$refunds)throw new \InvalidArgumentException('Unresolved paid order');
        }elseif($paymentStatus==='refunded'){
            $r=$refunds[0]??null;
            if($status!=='cancelled'||!$r||$r['status']!=='approved'||!is_int($r['approved_by'])||$r['approved_by']<1||!$r['approved_at']||AccountingPolicy::minor($r['amount'])!==$t)throw new \InvalidArgumentException('Refund evidence mismatch');
        }else throw new \InvalidArgumentException('Order not terminal');
        $sale=AccountingPolicy::sale($total,$tax,$service,$rows);
        return ['sale'=>$sale,'reversal'=>$paymentStatus==='refunded'?AccountingPolicy::reverse($sale):null];
    }
}
