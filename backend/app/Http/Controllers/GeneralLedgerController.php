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
    public function historicalPreview(Request $r,int $id,\App\Services\HistoricalTender $service)
    {
        try{return response()->json($service->preview($r->user(),$id))->header('Cache-Control','no-store, private');}
        catch(OrderException $e){return response()->json(['message'=>$e->getMessage()],$e->status)->header('Cache-Control','no-store, private');}
    }
    public function creditPreview(Request $r,int $id,\App\Services\PosCreditSales $service)
    {
        try{return response()->json($service->preview($r->user(),$id))->header('Cache-Control','no-store, private');}
        catch(OrderException $e){return response()->json(['message'=>$e->getMessage()],$e->status)->header('Cache-Control','no-store, private');}
    }
    public function creditAging(Request $r,\App\Services\PosCreditSales $service)
    {
        try{return response()->json($service->aging($r->user()))->header('Cache-Control','no-store, private');}
        catch(OrderException $e){return response()->json(['message'=>$e->getMessage()],$e->status)->header('Cache-Control','no-store, private');}
    }
    public function providerStatus(Request $r,\App\Services\MidtransStatusEvidence $service)
    {
        $d=$r->validate(['collection_entry_id'=>['required','integer','min:1'],'provider_order_id'=>['required','string','max:80','regex:/\A[A-Za-z0-9._-]+\z/']]);
        try{return response()->json($service->verify($r->user(),(int)$d['collection_entry_id'],$d['provider_order_id']))->header('Cache-Control','no-store, private');}
        catch(OrderException $e){return response()->json(['message'=>$e->getMessage()],$e->status)->header('Cache-Control','no-store, private');}
    }
    public function report(Request $r,GeneralLedgerReport $service)
    {
        abort_unless(FinanceAuthorizations::canRead($r->user()),403);
        $d=$r->validate(['from'=>['required_with:to','date_format:Y-m-d'],'to'=>['required_with:from','date_format:Y-m-d','after_or_equal:from']]);
        try{return response()->json($service->report($r->user(),$d['from']??null,$d['to']??null))->header('Cache-Control','no-store, private');}
        catch(OrderException $e){return response()->json(['message'=>$e->getMessage()],$e->status)->header('Cache-Control','no-store, private');}
    }
}
