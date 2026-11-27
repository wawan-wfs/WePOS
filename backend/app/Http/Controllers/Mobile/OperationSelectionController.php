<?php

namespace App\Http\Controllers\Mobile;

use App\Models\{Order,Product,ProductVariant,PurchaseOrder,Shift,Supplier};
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

final class OperationSelectionController
{
    public function index(Request $request,string $kind): JsonResponse
    {
        $u=$request->user();$store=$u->store_id;
        $permissions=match($kind){
            'shifts'=>['manage_shifts','access_pos'],
            'refunds'=>['refund_orders','access_pos'],
            'products','variant-products','variants'=>['view_inventory','stock_opname'],
            'warehouse-products','purchase-products','purchase-variants','suppliers','purchases'=>['view_inventory','manage_inventory'],
            default=>abort(404),
        };
        foreach($permissions as $permission)abort_unless($u->checkPermissionTo($permission,'web'),403);
        $input=$request->validate(['q'=>['nullable','string','max:80'],'page'=>['sometimes','integer','min:1','max:10000']]);
        $q=trim($input['q']??'');
        $query=match($kind){
            'shifts'=>Shift::where('store_id',$store)->where('user_id',$u->id)->open(),
            'refunds'=>Order::where('store_id',$store)->where('user_id',$u->id)->where('status','completed')->where('payment_status','paid')
                ->whereHas('shift',fn($s)=>$s->where('store_id',$store)->where('user_id',$u->id)->open())
                ->whereDoesntHave('refunds')->whereHas('payments')->whereDoesntHave('payments',fn($p)=>$p->where('payment_method','!=','cash')),
            'products'=>Product::where('store_id',$store)->active()->where('track_stock',true)->where('stock_mode','product'),
            'variant-products'=>Product::where('store_id',$store)->active()->where('track_stock',true)->where('stock_mode','product')->whereHas('variants',fn($v)=>$v->where('is_active',true)),
            'variants'=>ProductVariant::where('is_active',true)->whereHas('product',fn($p)=>$p->where('store_id',$store)->active()->where('stock_mode','variant'))->with('product:id,name,store_id'),
            'warehouse-products'=>Product::where('store_id',$store)->active()->where('track_stock',true),
            'purchase-products'=>Product::where('store_id',$store)->active()->where('stock_mode','product'),
            'purchase-variants'=>ProductVariant::where('is_active',true)->whereHas('product',fn($p)=>$p->where('store_id',$store)->active()->where('stock_mode','variant')->where('track_stock',true))->with('product:id,name,store_id')->when(!\App\Services\VariantStock::enabled(),fn($q)=>$q->whereRaw('1=0')),
            'suppliers'=>Supplier::where('store_id',$store)->active(),
            'purchases'=>PurchaseOrder::where('store_id',$store)->whereIn('status',['pending','ordered','partial']),
        };
        if($q!==''){
            match($kind){
                'shifts'=>$query->when(ctype_digit($q),fn($x)=>$x->whereKey((int)$q),fn($x)=>$x->whereRaw('1=0')),
                'refunds'=>$query->where('order_number','like','%'.$q.'%'),
                'purchases'=>$query->where('po_number','like','%'.$q.'%'),
                'products','variant-products','purchase-products','warehouse-products'=>$query->search($q),
                default=>$query->where('name','like','%'.$q.'%'),
            };
        }
        $page=$query->orderByDesc('id')->paginate(30,['*'],'page',$input['page']??1);
        $data=$page->getCollection()->map(fn($x)=>match($kind){
            'shifts'=>['id'=>$x->id,'name'=>'Shift #'.$x->id,'detail'=>$x->opened_at?->toISOString()],
            'refunds'=>['id'=>$x->id,'name'=>$x->order_number,'detail'=>'Total Rp '.$x->total,'amount'=>$x->total],
            'products','variant-products','purchase-products','warehouse-products'=>['id'=>$x->id,'name'=>$x->name,'detail'=>'SKU '.$x->sku.' • stok '.$x->stock_quantity,'stock'=>(int)$x->stock_quantity],
            'variants'=>['id'=>$x->id,'name'=>$x->product->name.' / '.$x->name,'detail'=>'Stok '.$x->stock_quantity.' • rev '.$x->stock_revision,
                'product_id'=>$x->product_id,'stock'=>(int)$x->stock_quantity,'revision'=>(int)$x->stock_revision],
            'purchase-variants'=>['id'=>$x->id,'name'=>$x->product->name.' / '.$x->name,'detail'=>'Stok '.$x->stock_quantity,'product_id'=>$x->product_id,'cost_price'=>$x->cost_price],
            'suppliers'=>['id'=>$x->id,'name'=>$x->name,'detail'=>$x->category],
            'purchases'=>['id'=>$x->id,'name'=>$x->po_number,'detail'=>$x->status],
        });
        return response()->json(['data'=>$data->values(),'meta'=>['current_page'=>$page->currentPage(),'last_page'=>$page->lastPage()],
            'preview_only'=>true])->header('Cache-Control','no-store, private');
    }
}
