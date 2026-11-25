<?php

namespace App\Http\Controllers;

use App\Services\PaymentReconciliation;
use App\Support\Period;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ReconciliationController extends Controller
{
    public function index(Request $request,PaymentReconciliation $service)
    {
        $user=$request->user();
        abort_unless($user->is_active && $user->store?->is_active && $user->checkPermissionTo('view_reports','web'),403);
        $request->validate(['period'=>['sometimes','in:today,yesterday,7days,30days']]);
        abort_if($request->hasAny(['from','to']),422);
        return Inertia::render('Operations/Reconciliation',['report'=>$service->report($user,Period::fromRequest($request))]);
    }
}
