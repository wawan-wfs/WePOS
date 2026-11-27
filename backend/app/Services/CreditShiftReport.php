<?php
namespace App\Services;
use App\Models\Shift;
use Illuminate\Support\Facades\DB;

/** Credit sale attributed to its original shift; collections to the actual drawer. */
final class CreditShiftReport
{
    public function report(Shift $shift): array
    {
        $rows=DB::table('pos_credit_accounts as a')->join('orders as o','o.id','=','a.order_id')
            ->where('a.store_id',$shift->store_id)->where('o.store_id',$shift->store_id)->where('o.shift_id',$shift->id)->orderBy('a.id')->limit(1001)->get(['a.*']);
        if($rows->count()>1000)throw new OrderException('Batas akun kredit shift.',409);
        $gross=0;$void=0;$ar=0;$cash=0;$noncash=0;$count=0;
        foreach($rows as $a){
            $s=app(PosCreditSales::class)->state($a);
            $v=LedgerReconciliationPolicy::add((int)$a->amount_minor,LedgerReconciliationPolicy::add((int)$a->deposit_minor,(int)$a->noncash_minor));
            if($s['state']==='void'){$void=LedgerReconciliationPolicy::add($void,$v);continue;}
            $gross=LedgerReconciliationPolicy::add($gross,$v);$count++;
            $ar=LedgerReconciliationPolicy::add($ar,$s['outstanding_minor']);
            $cash=LedgerReconciliationPolicy::add($cash,(int)$a->deposit_minor);
            $noncash=LedgerReconciliationPolicy::add($noncash,(int)$a->noncash_minor);
        }
        return ['recognized_credit_sales_minor'=>$gross,'voided_gross_minor'=>$void,'outstanding_minor'=>$ar,'cash_deposit_minor'=>$cash,
            'noncash_deposit_minor'=>$noncash,'recognized_credit_orders'=>$count,'basis'=>'current_state_of_origin_shift',
            'drawer'=>app(CreditCashEvidence::class)->shiftSummary($shift)];
    }
}
