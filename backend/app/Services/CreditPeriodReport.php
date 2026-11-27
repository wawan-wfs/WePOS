<?php
namespace App\Services;

use App\Models\User;
use App\Support\Period;
use Illuminate\Support\Facades\DB;

/** Posting-period movements; collections are not sales. Never add drawer totals twice. */
final class CreditPeriodReport
{
    public function report(User $u,Period $p): array
    {
        if(!FinanceAuthorizations::canRead($u))throw new OrderException('Akses kredit ditolak.',403);
        $totals=array_fill_keys(['issued_gross_minor','issued_ar_minor','deposit_minor','noncash_deposit_minor','noncash_refunded_minor','void_gross_minor','void_ar_minor','deposit_refunded_minor','cash_collection_minor','external_collection_minor','cash_reverse_minor','external_reverse_minor'],0);
        try{
            $rows=DB::table('pos_credit_entries')->where('store_id',$u->store_id)->whereBetween('created_at',[$p->start,$p->end])->orderBy('id')->limit(1001)->get();
            if($rows->count()>1000)throw new \InvalidArgumentException('Limit');
            foreach($rows as $r){
                $lines=app(PosCreditSales::class)->verifiedLines($r);
                $cash=0;$ar=0;$noncash=0;
                foreach($lines as $l){
                    if(in_array($l['account'],CreditTenderPolicy::ACCOUNTS,true))$noncash+=(int)$l['debit']-(int)$l['credit'];
                    if($l['account']==='cash')$cash+=(int)$l['debit']-(int)$l['credit'];
                    if($l['account']==='accounts_receivable')$ar+=(int)$l['debit']-(int)$l['credit'];
                }
                $v=(int)$r->amount_minor;
                $add=match($r->kind){
                    'issue'=>['issued_gross_minor'=>$v,'issued_ar_minor'=>$ar,'deposit_minor'=>$cash,'noncash_deposit_minor'=>$noncash],
                    'void'=>['void_gross_minor'=>$v-$cash-$noncash,'void_ar_minor'=>$v,'deposit_refunded_minor'=>-$cash,'noncash_refunded_minor'=>-$noncash],
                    'collection'=>[$cash?'cash_collection_minor':'external_collection_minor'=>$v],
                    'collection_reverse'=>[$cash?'cash_reverse_minor':'external_reverse_minor'=>$v],
                    default=>throw new \InvalidArgumentException('Kind')
                };
                foreach($add as $k=>$n){if($n<0||$n>FinanceControlPolicy::MAX-$totals[$k])throw new \InvalidArgumentException('Overflow');$totals[$k]+=$n;}
            }
            return ['complete'=>true,'basis'=>'posting_period','cash_included_in_drawer_logs'=>true]+$totals;
        }catch(OrderException|\InvalidArgumentException){
            return ['complete'=>false,'basis'=>'posting_period','cash_included_in_drawer_logs'=>true]+array_fill_keys(array_keys($totals),null);
        }
    }
}
