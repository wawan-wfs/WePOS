<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

final class WarehouseBalanceController extends Controller
{
    public function index(Request $request)
    {
        $u=$request->user();
        abort_unless($u->is_active&&$u->store?->is_active&&$u->checkPermissionTo('view_inventory','web'),403);
        $data=$request->validate(['q'=>['nullable','string','max:80'],'page'=>['sometimes','integer','min:1','max:1000']]);
        $q=trim($data['q']??'');
        $rows=DB::table('warehouse_stock_balances as b')
            ->join('products as p',fn($j)=>$j->on('p.id','=','b.product_id')->on('p.store_id','=','b.store_id'))
            ->join('warehouse_stock_profiles as f',fn($j)=>$j->on('f.product_id','=','b.product_id')->on('f.store_id','=','b.store_id'))
            ->join('warehouses as w',fn($j)=>$j->on('w.id','=','b.warehouse_id')->on('w.store_id','=','b.store_id'))
            ->leftJoin('product_variants as v',fn($j)=>$j->on('v.id','=','b.variant_key')->on('v.product_id','=','p.id'))
            ->where('b.store_id',$u->store_id)->where('p.warehouse_tracking',true)
            ->when($q!=='',fn($x)=>$x->where(fn($y)=>$y->where('p.name','like','%'.$q.'%')->orWhere('p.sku','like','%'.$q.'%')->orWhere('w.name','like','%'.$q.'%')))
            ->orderBy('p.name')->orderBy('p.id')->orderBy('b.variant_key')->orderBy('w.name')->orderBy('b.id')
            ->paginate(30,['b.id','p.name as product','v.name as variant','w.name as warehouse','b.quantity','b.revision',
                'p.stock_mode','f.default_warehouse_id','b.warehouse_id'],'page',$data['page']??1);
        $payload=['rows'=>$rows->items(),'page'=>$rows->currentPage(),'last_page'=>$rows->lastPage(),'total'=>$rows->total(),'q'=>$q,
            'pilot_enabled'=>(bool)config('mobile_checkout.warehouse_stock_enabled'),'as_of'=>now()->toISOString()];
        if($request->expectsJson())return response()->json($payload)->header('Cache-Control','no-store, private');
        return Inertia::render('Inventory/WarehouseBalances',$payload)->toResponse($request)->header('Cache-Control','no-store, private');
    }
}
