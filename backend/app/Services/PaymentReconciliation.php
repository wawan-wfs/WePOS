<?php

namespace App\Services;

use App\Models\User;
use App\Support\Period;
use Illuminate\Support\Facades\DB;

final class PaymentReconciliation
{
    public function report(User $user, Period $period): array
    {
        abort_unless($user->checkPermissionTo('view_reports','web'),403);
        $base = DB::table('orders')->where('orders.store_id',$user->store_id)
            ->whereNull('orders.deleted_at')->where('orders.payment_status','paid')
            ->where('orders.status','!=','cancelled')
            ->whereBetween('orders.created_at',[$period->start,$period->end]);
        // Aggregate payment rows once per order so split tenders do not multiply revenue.
        $payments = DB::table('payments')->whereIn('order_id',(clone $base)->select('orders.id'))
            ->groupBy('order_id')->selectRaw('order_id,SUM(amount) as posted');
        $joined = (clone $base)->leftJoinSub($payments,'p',fn($join)=>$join->on('orders.id','=','p.order_id'));
        $summary = (clone $joined)->selectRaw('COUNT(orders.id) as transactions, COALESCE(SUM(orders.total),0) as billed, COALESCE(SUM(p.posted),0) as posted')->first();
        $mismatch = (clone $joined)->whereRaw('ABS(orders.total - COALESCE(p.posted,0)) > 0.005');
        $daily = (clone $joined)->groupByRaw('DATE(orders.created_at)')
            ->selectRaw('DATE(orders.created_at) as day, COUNT(orders.id) as transactions, SUM(orders.total) as billed, COALESCE(SUM(p.posted),0) as posted')
            ->orderBy('day')->get()->keyBy('day');
        $days=[];
        for ($day=$period->start->copy()->startOfDay();$day->lte($period->end);$day->addDay()) {
            $row=$daily->get($day->toDateString());
            $days[]=['day'=>$day->toDateString(),'transactions'=>(int)($row->transactions??0),
                'billed'=>(float)($row->billed??0),'posted'=>(float)($row->posted??0)];
        }
        $refunds=DB::table('refunds')->join('orders','orders.id','=','refunds.order_id')
            ->where('orders.store_id',$user->store_id)->where('refunds.status','approved')
            ->whereBetween('refunds.approved_at',[$period->start,$period->end])
            ->selectRaw('COUNT(refunds.id) as count,COALESCE(SUM(refunds.amount),0) as amount')->first();
        return [
            'period'=>$period->key,'from'=>$period->start->toDateString(),'to'=>$period->end->toDateString(),
            'timezone'=>config('app.timezone'),'currency'=>$user->store->currency,
            'summary'=>['transactions'=>(int)$summary->transactions,'billed'=>(float)$summary->billed,
                'posted'=>(float)$summary->posted,'difference'=>round((float)$summary->billed-(float)$summary->posted,2),
                'mismatches'=>(clone $mismatch)->count(),'refund_count'=>(int)$refunds->count,'refund_amount'=>(float)$refunds->amount],
            'daily'=>$days,
            'mismatches'=>$mismatch->orderByDesc('orders.id')->limit(30)
                ->select('orders.id','orders.order_number','orders.total as billed',DB::raw('COALESCE(p.posted,0) as posted'))->get(),
            'as_of'=>now()->toISOString(),
            'basis'=>'current_paid_orders_by_creation_date_and_approved_refunds_by_approval_date',
        ];
    }
}
