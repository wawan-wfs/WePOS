<?php
namespace App\Http\Controllers;

use App\Services\{FinanceAuthorizations,GeneralLedgerReport,OrderException};
use Illuminate\Http\Request;
use Inertia\Inertia;

final class GeneralLedgerController extends Controller
{
    public function index(Request $r)
    {
        abort_unless(FinanceAuthorizations::canRead($r->user()),403);
        return Inertia::render('Operations/GeneralLedger');
    }
    public function aging(Request $r,\App\Services\ReceivableGl $service)
    {
        abort_unless(FinanceAuthorizations::canRead($r->user()),403);
        try{return response()->json($service->aging($r->user()))->header('Cache-Control','no-store, private');}
        catch(OrderException $e){return response()->json(['message'=>$e->getMessage()],$e->status)->header('Cache-Control','no-store, private');}
    }
    public function report(Request $r,GeneralLedgerReport $service)
    {
        abort_unless(FinanceAuthorizations::canRead($r->user()),403);
        try{return response()->json($service->report($r->user()))->header('Cache-Control','no-store, private');}
        catch(OrderException $e){return response()->json(['message'=>$e->getMessage()],$e->status)->header('Cache-Control','no-store, private');}
    }
}
