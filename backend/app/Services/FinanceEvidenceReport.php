<?php
namespace App\Services;

use App\Models\User;
use App\Support\Period;
use Illuminate\Support\Facades\DB;

/** Period movements only, not opening balances or complete general ledger. */
final class FinanceEvidenceReport
{
    public function report(User $u,Period $p): array
    {
        if(!FinanceAuthorizations::canRead($u))throw new OrderException('Akses finansial ditolak.',403);
        $entries=DB::table('accounting_entries')->where('store_id',$u->store_id)
            ->whereBetween('created_at',[$p->start,$p->end])->orderBy('id')->limit(1001)->get();
        $accounts=[];$invalid=0;$limit=$entries->count()>1000;
        if(!$limit){
            $rows=DB::table('accounting_lines')->whereIn('entry_id',$entries->pluck('id'))->orderBy('account')->limit(8001)->get();
            $limit=$rows->count()>8000;
            if(!$limit){
                $groups=$rows->groupBy('entry_id');
                foreach($entries as $e){
                    try{
                        $lines=AccountingPolicy::balanced(($groups->get($e->id)??collect())->map(fn($l)=>['account'=>$l->account,'debit'=>(int)$l->debit,'credit'=>(int)$l->credit])->all());
                        if($e->currency!=='IDR'||$e->policy!=='internal-tender-v1'||!hash_equals($e->digest,hash('sha256',json_encode($lines,JSON_THROW_ON_ERROR))))throw new \InvalidArgumentException('Journal evidence');
                        $next=$accounts;
                        foreach($lines as $l){
                            $k=$l['account'];$next[$k]??=['account'=>$k,'debit'=>0,'credit'=>0];
                            foreach(['debit','credit'] as $side){
                                if($l[$side]>AccountingPolicy::MAX-$next[$k][$side])throw new \InvalidArgumentException('Overflow');
                                $next[$k][$side]+=$l[$side];
                            }
                        }
                        $accounts=$next;
                    }catch(\InvalidArgumentException){$invalid++;}
                }
            }
        }
        ksort($accounts,SORT_STRING);
        $cost=DB::table('standard_cost_snapshots')->where('store_id',$u->store_id)
            ->whereBetween('created_at',[$p->start,$p->end])->orderBy('id')->limit(10001)->get(['kind','unit_minor','quantity','value_minor']);
        $credits=DB::table('finance_authorizations')->where('store_id',$u->store_id)->where('kind','supplier_credit')
            ->where('state','approved')->whereBetween('decided_at',[$p->start,$p->end])->limit(10001)->get(['amount_minor']);
        $costTotals=['sale'=>0,'reversal'=>0];$creditTotal=0;$referencesComplete=$cost->count()<=10000&&$credits->count()<=10000;
        if($referencesComplete){
            try{
                foreach($cost as $r){
                    if(!isset($costTotals[$r->kind])||AccountingPolicy::extendedCost((int)$r->unit_minor,(int)$r->quantity)!==(int)$r->value_minor||
                        (int)$r->value_minor>AccountingPolicy::MAX-$costTotals[$r->kind])throw new \InvalidArgumentException('Cost evidence');
                    $costTotals[$r->kind]+=(int)$r->value_minor;
                }
                foreach($credits as $r){
                    if((int)$r->amount_minor<1||(int)$r->amount_minor>AccountingPolicy::MAX-$creditTotal)throw new \InvalidArgumentException('Credit evidence');
                    $creditTotal+=(int)$r->amount_minor;
                }
            }catch(\InvalidArgumentException){$referencesComplete=false;}
        }
        $actual=DB::table('actual_cost_snapshots')->where('store_id',$u->store_id)
            ->whereBetween('created_at',[$p->start,$p->end])->limit(10001)->get(['kind','method','cost_minor']);
        $actualTotals=['sale'=>0,'reversal'=>0];$actualComplete=$actual->count()<=10000;$methods=[];
        if($actualComplete)foreach($actual as $r){
            if(!isset($actualTotals[$r->kind])||!in_array($r->method,['fifo','weighted_average'],true)||(int)$r->cost_minor<0||
                (int)$r->cost_minor>AccountingPolicy::MAX-$actualTotals[$r->kind]){$actualComplete=false;break;}
            $actualTotals[$r->kind]+=(int)$r->cost_minor;$methods[$r->method]=true;
        }
        return ['pos_credit'=>app(CreditPeriodReport::class)->report($u,$p),'receivable'=>app(ReceivableGl::class)->period($u,$p),'payable'=>app(ProcurementAccounts::class)->period($u,$p),'actual_cost'=>['complete'=>$actualComplete,'methods'=>array_keys($methods),'count'=>$actualComplete?$actual->count():null,
            'sale_minor'=>$actualComplete?$actualTotals['sale']:null,'reversal_minor'=>$actualComplete?$actualTotals['reversal']:null,'gl_posted'=>false,'snapshot_only'=>true],
            'basis'=>'prospective_internal_tender_v1_period_movements','currency'=>'IDR','journal_complete'=>!$limit&&$invalid===0,
            'limit_exceeded'=>$limit,'invalid_entries'=>$limit?null:$invalid,'entries'=>$limit?null:$entries->count(),
            'accounts'=>$limit?[]:array_values($accounts),'references_complete'=>$referencesComplete,
            'cost_sale_minor'=>$referencesComplete?$costTotals['sale']:null,'cost_reversal_minor'=>$referencesComplete?$costTotals['reversal']:null,
            'approved_credit_minor'=>$referencesComplete?$creditTotal:null,'provider_settlement_verified'=>false,'full_general_ledger'=>false];
    }
}
