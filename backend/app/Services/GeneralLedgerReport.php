<?php
namespace App\Services;

use App\Models\{Product,User};
use Illuminate\Support\Facades\DB;

/** Cumulative trial balance of enrolled pilot journals, not a statutory whole-store statement. */
final class GeneralLedgerReport
{
    public function report(User $u,?string $from=null,?string $to=null): array
    {
        if(!FinanceAuthorizations::canRead($u))throw new OrderException('Akses GL ditolak.',403);
        return DB::transaction(function()use($u,$from,$to){
            $store=(int)$u->store_id;
            \App\Models\Store::whereKey($store)->lockForUpdate()->firstOrFail();
            $inventoryBalance=0;$arBalance=0;$apBalance=0;
            $profiles=DB::table('inventory_gl_profiles')->where('store_id',$store)->orderBy('product_id')->orderBy('variant_key')->limit(51)->get();
            if($profiles->count()>50)throw new OrderException('Profil GL melebihi batas laporan.',409);
            // Verify each enrolled inventory source with no writes. Reject gaps instead of presenting a partial balance.
            $historyCount=0;
            foreach($profiles as $p){
                $historyCount+=DB::table('stock_ledgers')->where('store_id',$store)->where('product_id',$p->product_id)
                    ->when((int)$p->variant_key!==0,fn($q)=>$q->where('variant_id',$p->variant_key),fn($q)=>$q->whereNull('variant_id'))->count();
                if($historyCount>10000)throw new OrderException('Total histori persediaan melebihi batas laporan.',409);
                $product=Product::withTrashed()->where('store_id',$store)->whereKey($p->product_id)->lockForUpdate()->firstOrFail();
                $valuation=app(InventoryGl::class)->sync($u,$product,(int)$p->variant_key,false);
                $inventoryBalance=LedgerReconciliationPolicy::add($inventoryBalance,$valuation['value_minor']);
            }
            $accounts=DB::table('pos_credit_accounts')->where('store_id',$store)->limit(201)->get();
            if($accounts->count()>200)throw new OrderException('Batas akun piutang POS.',409);
            foreach($accounts as $account){$state=app(PosCreditSales::class)->state($account);$arBalance=LedgerReconciliationPolicy::add($arBalance,$state['outstanding_minor']);}
            $sets=[];$counts=[];$dated=[];
            $tender=DB::table('accounting_entries')->where('store_id',$store)->orderBy('id')->limit(1001)->get();
            if($tender->count()>1000)throw new OrderException('Jurnal tender melebihi batas laporan.',409);
            $lines=DB::table('accounting_lines')->whereIn('entry_id',$tender->pluck('id'))->orderBy('account')->limit(8001)->get();
            if($lines->count()>8000)throw new OrderException('Baris tender melebihi batas laporan.',409);
            $groups=$lines->groupBy('entry_id');
            foreach($tender as $e){
                try{
                    $l=AccountingPolicy::balanced(($groups->get($e->id)??collect())->map(fn($r)=>['account'=>$r->account,'debit'=>(int)$r->debit,'credit'=>(int)$r->credit])->all());
                    if($e->currency!=='IDR'||$e->policy!=='internal-tender-v1'||!hash_equals($e->digest,hash('sha256',json_encode($l,JSON_THROW_ON_ERROR))))throw new \InvalidArgumentException('Tender evidence');
                    app(LedgerSourceCoverage::class)->tender($e,$l);
                    $sets[]=$l;$dated[]=['date'=>substr((string)$e->created_at,0,10),'lines'=>$l];
                }catch(\InvalidArgumentException){throw new OrderException('Bukti tender tidak valid.',409);}
            }
            $counts['tender']=$tender->count();
            foreach(['supplier_payable_entries'=>'payable','receivable_gl_entries'=>'receivable','inventory_gl_entries'=>'inventory','entity_gl_entries'=>'entity','pos_credit_entries'=>'pos_credit','provider_payout_entries'=>'provider_payout'] as $table=>$kind){
                $rows=DB::table($table)->where('store_id',$store)->orderBy('id')->limit(5001)->get();
                if($rows->count()>5000)throw new OrderException('Jurnal '.$kind.' melebihi batas laporan.',409);
                foreach($rows as $r){
                    if($kind==='payable'){
                        $sets[]=app(ProcurementAccounts::class)->verifiedLines($r);
                        if($r->kind==='invoice')$apBalance=LedgerReconciliationPolicy::add($apBalance,app(ProcurementAccounts::class)->balance($u,$r));
                    }elseif($kind==='receivable'){
                        $sets[]=app(ReceivableGl::class)->verifiedLines($r);
                        if($r->kind==='opening')$arBalance=LedgerReconciliationPolicy::add($arBalance,app(ReceivableGl::class)->balance($u,$r));
                    }
                    elseif($kind==='pos_credit')$sets[]=app(PosCreditSales::class)->verifiedLines($r);
                    elseif($kind==='provider_payout')$sets[]=app(ProviderPayoutEvidence::class)->verifiedLines($r);
                    elseif($kind==='entity')$sets[]=app(EntityLedger::class)->verifiedLines($r);
                    else{
                        if(!$profiles->contains(fn($p)=>(int)$p->id===(int)$r->profile_id))throw new OrderException('Profil jurnal tidak ditemukan.',409);
                        $sets[]=json_decode($r->lines,true,512,JSON_THROW_ON_ERROR);
                    }
                    $dated[]=['date'=>substr((string)$r->created_at,0,10),'lines'=>$sets[count($sets)-1]];
                }
                $counts[$kind]=$rows->count();
            }
            try{$trial=FinanceControlPolicy::trial($sets);$reconciled=LedgerReconciliationPolicy::compare($trial,$inventoryBalance,$apBalance,$arBalance);
                $period=$from!==null&&$to!==null?LedgerPeriodPolicy::report($dated,$from,$to):null;}
            catch(\InvalidArgumentException){throw new OrderException('Neraca pilot tidak seimbang atau melampaui batas.',409);}
            return $trial+['counts'=>$counts,'inventory_profiles'=>$profiles->count(),'currency'=>'IDR',
                'posting_period'=>$period,'source_coverage'=>app(LedgerSourceCoverage::class)->gaps($u),'subledger_reconciliation'=>$reconciled,'scope'=>'enrolled_pilot_entries_only','full_general_ledger'=>false,'provider_settlement_verified'=>false];
        },3);
    }
}
