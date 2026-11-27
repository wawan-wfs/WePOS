<?php
namespace App\Services;

use App\Models\{CashDrawerLog,Shift,User};
use Illuminate\Support\Facades\DB;

/** Bind actual operator-attested cash to a live drawer. Existing cash-in/out totals include it once. */
final class CreditCashEvidence
{
    public function plan(User $u,array $auth,int $signed,?int $originalShift=null): ?Shift
    {
        $shiftId=$auth['credit_shift_id']??null;
        if($signed===0){
            if($shiftId!==null)throw new OrderException('Shift hanya untuk mutasi kas kredit.',422);
            return null;
        }
        if(DB::transactionLevel()<1||!$shiftId||($originalShift!==null&&(int)$shiftId!==$originalShift)||
            ($signed>0&&!config('mobile_checkout.pos_credit_cash_enabled')))
            throw new OrderException('Pilot kas kredit atau shift tidak valid.',409);
        $requester=(int)($auth['requested_by']??$u->id);
        $operator=User::where('store_id',$u->store_id)->whereKey($requester)->where('is_active',true)->first();
        $shift=Shift::where('store_id',$u->store_id)->where('user_id',$requester)->whereKey($shiftId)->lockForUpdate()->first();
        if(!$operator||!$operator->checkPermissionTo('access_pos','web')||!$shift||!$shift->isOpen())
            throw new OrderException('Shift kas aktif milik operator pemohon wajib.',409);
        // Check available drawer balance for refunds; physical cash still requires operator confirmation.
        if($signed<0&&round($shift->calculateExpectedCash()*100)<-$signed)throw new OrderException('Saldo kas shift tidak mencukupi.',409);
        return $shift;
    }
    public function append(User $u,object $auth,int $entry,int $signed,?Shift $shift): void
    {
        if(!$signed)return;
        if(!$shift||!$shift->isOpen()||(int)$shift->store_id!==(int)$u->store_id||
            (int)$shift->user_id!==(int)$auth->requested_by||(int)$shift->id!==(int)$auth->credit_shift_id)
            throw new OrderException('Bukti shift kas berubah.',409);
        $log=CashDrawerLog::create(['shift_id'=>$shift->id,'user_id'=>$auth->requested_by,'type'=>$signed>0?'cash_in':'cash_out',
            'amount'=>CreditCashPolicy::decimal(abs($signed)),'reason'=>'POS credit entry #'.$entry,'notes'=>'Approved finance authorization #'.$auth->id]);
        DB::table('pos_credit_cash_movements')->insert(['store_id'=>$u->store_id,'entry_id'=>$entry,'shift_id'=>$shift->id,
            'cash_log_id'=>$log->id,'operator_id'=>$auth->requested_by,'signed_minor'=>$signed,'created_at'=>now()]);
    }
    public function verify(object $entry,object $auth,int $signed): void
    {
        $row=DB::table('pos_credit_cash_movements')->where('entry_id',$entry->id)->first();
        if(!$signed){
            if($row||$auth->credit_shift_id!==null)throw new \InvalidArgumentException('Unexpected cash evidence');
            return;
        }
        $shift=$row?Shift::where('store_id',$entry->store_id)->whereKey($row->shift_id)->first():null;
        $log=$row?CashDrawerLog::find($row->cash_log_id):null;
        if(!$row||!$shift||!$log||(int)$row->store_id!==(int)$entry->store_id||(int)$row->signed_minor!==$signed||
            (int)$row->shift_id!==(int)$auth->credit_shift_id||(int)$row->operator_id!==(int)$auth->requested_by||
            (int)$shift->user_id!==(int)$row->operator_id||(int)$log->shift_id!==(int)$shift->id||(int)$log->user_id!==(int)$row->operator_id||
            $log->type!==($signed>0?'cash_in':'cash_out')||AccountingPolicy::minor($log->amount)!==abs($signed)||
            $log->reason!=='POS credit entry #'.$entry->id||$log->notes!=='Approved finance authorization #'.$auth->id)
            throw new \InvalidArgumentException('Cash drawer evidence mismatch');
    }
    public function shiftSummary(Shift $shift): array
    {
        $rows=DB::table('pos_credit_cash_movements')->where('store_id',$shift->store_id)->where('shift_id',$shift->id)->limit(1001)->get();
        if($rows->count()>1000)throw new OrderException('Batas histori kas kredit shift.',409);
        $in=0;$out=0;
        foreach($rows as $r){
            $entry=DB::table('pos_credit_entries')->where('store_id',$shift->store_id)->where('id',$r->entry_id)->first();
            if(!$entry)throw new OrderException('Bukti kas kredit hilang.',409);
            app(PosCreditSales::class)->verifiedLines($entry);
            $v=(int)$r->signed_minor;
            if($v>0){if($v>FinanceControlPolicy::MAX-$in)throw new OrderException('Batas kas kredit.',409);$in+=$v;}
            else{if(-$v>FinanceControlPolicy::MAX-$out)throw new OrderException('Batas kas kredit.',409);$out-=$v;}
        }
        // Already included in drawer cash_in/out. Never add these values a second time.
        return ['cash_in_minor'=>$in,'cash_out_minor'=>$out,'net_minor'=>$in-$out,'included_in_cash_logs'=>true];
    }
}
