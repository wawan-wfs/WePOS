<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Table;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

final class CheckoutSelectionController
{
    public function index(Request $request,string $kind): JsonResponse
    {
        $user=$request->user();
        abort_unless($user->checkPermissionTo('access_pos','web')&&$user->checkPermissionTo('create_order','web'),403);
        abort_unless(in_array($kind,['customers','tables'],true),404);
        $input=$request->validate(['q'=>['nullable','string','max:80'],'page'=>['sometimes','integer','min:1','max:10000']]);
        $store=$user->store_id;
        if ($kind==='customers') {
            abort_unless($user->checkPermissionTo('view_customers','web'),403);
            $query=Customer::where('store_id',$store);
        }else{
            $query=Table::where('store_id',$store)->active()->available()
                ->whereNotIn('name',Order::where('store_id',$store)->active()->where('order_type','dine_in')
                    ->whereNotNull('table_number')->select('table_number'));
        }
        $page=$query->when(!empty($input['q']),fn($q)=>$q->where('name','like','%'.$input['q'].'%'))
            ->orderBy('name')->orderBy('id')->paginate(30,['id','name'],'page',$input['page']??1);
        return response()->json(['data'=>$page->items(),
            'meta'=>['current_page'=>$page->currentPage(),'last_page'=>$page->lastPage()],
            'preview_only'=>true])->header('Cache-Control','no-store, private');
    }
}
