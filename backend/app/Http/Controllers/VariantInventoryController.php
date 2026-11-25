<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class VariantInventoryController extends Controller
{
    public function index(Request $request)
    {
        $u=$request->user();
        abort_unless($u->checkPermissionTo('view_inventory','web'),403);
        $data=$request->validate(['q'=>['nullable','string','max:80'],'product_id'=>['nullable','integer','min:1'],
            'page'=>['sometimes','integer','min:1','max:10000'],'variant_page'=>['sometimes','integer','min:1','max:10000']]);
        $base=Product::where('store_id',$u->store_id)->where('stock_mode','variant');
        $page=(clone $base)->when(!empty($data['q']),fn($q)=>$q->search($data['q']))
            ->withSum('variants as allocated','stock_quantity')->withCount('variants')
            ->orderBy('name')->orderBy('id')->paginate(25,['*'],'page',$data['page']??1);
        $rows=$page->getCollection()->map(fn($p)=>[
            'id'=>$p->id,'name'=>$p->name,'sku'=>$p->sku,'stock'=>(int)$p->stock_quantity,
            'allocated'=>(int)$p->allocated,'variants_count'=>$p->variants_count,'active'=>(bool)$p->is_active,
        ]);
        $selected=null;$variants=null;
        if(!empty($data['product_id'])){
            $p=(clone $base)->findOrFail($data['product_id']);
            $selected=['id'=>$p->id,'name'=>$p->name];
            $variants=ProductVariant::where('product_id',$p->id)->orderBy('name')->orderBy('id')
                ->paginate(30,['id','name','sku','stock_quantity','stock_revision','is_active'],'variant_page',$data['variant_page']??1);
        }
        $payload=['rows'=>$rows,'meta'=>['current_page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()],
            'selected'=>$selected,'variants'=>$variants,'filters'=>['q'=>$data['q']??'','product_id'=>$data['product_id']??null],
            'as_of'=>now()->toISOString(),'enabled'=>\App\Services\VariantStock::enabled()];
        return Inertia::render('Inventory/Variants',$payload);
    }
}
