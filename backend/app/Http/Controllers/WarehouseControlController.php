<?php

namespace App\Http\Controllers;

use App\Services\WarehouseControl;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class WarehouseControlController extends Controller
{
    public function index(Request $request,WarehouseControl $control)
    {
        $u=$request->user();
        $modules=$control->modules($u);
        abort_unless($modules,403);
        $data=$request->validate(['module'=>['nullable','in:locations,inbound,inbound-lines,stock,ledger'],
            'id'=>['nullable','integer','min:1'],'q'=>['nullable','string','max:80'],'page'=>['sometimes','integer','min:1','max:1000']]);
        $kind=$data['module']??$modules[0];
        return Inertia::render('Inventory/WarehouseControl',[
            'modules'=>$modules,'result'=>$control->listing($u,$kind,$data),'filters'=>$data,
        ])->toResponse($request)->header('Cache-Control','no-store, private');
    }

    public function modules(Request $request,WarehouseControl $control)
    {
        $modules=$control->modules($request->user());
        abort_unless($modules,403);
        return response()->json(['modules'=>$modules,'read_only'=>true])->header('Cache-Control','no-store, private');
    }

    public function listing(Request $request,string $kind,WarehouseControl $control)
    {
        $data=$request->validate(['id'=>['nullable','integer','min:1'],'q'=>['nullable','string','max:80'],
            'page'=>['sometimes','integer','min:1','max:1000']]);
        return response()->json($control->listing($request->user(),$kind,$data))->header('Cache-Control','no-store, private');
    }
}
