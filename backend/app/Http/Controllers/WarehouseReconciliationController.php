<?php
namespace App\Http\Controllers;
use App\Services\{WarehouseReconciliation,OrderException};
use Illuminate\Http\Request;
final class WarehouseReconciliationController extends Controller
{
    public function report(Request $r,int $id,WarehouseReconciliation $service)
    {
        try{return response()->json($service->report($r->user(),$id))->header('Cache-Control','no-store, private');}
        catch(OrderException $e){return response()->json(['message'=>$e->getMessage()],$e->status)->header('Cache-Control','no-store, private');}
    }
}
