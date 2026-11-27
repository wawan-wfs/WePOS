<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
                ->paginate(30,['id','name','sku','stock_quantity','stock_revision','is_active','cost_price'],'variant_page',$data['variant_page']??1);
        }
        // Estimated latest-cost valuation, not historical COGS. Unknown costs remain unknown.
        $costs=DB::table('product_variants as v')->join('products as p','p.id','=','v.product_id')
            ->where('p.store_id',$u->store_id)->whereNull('p.deleted_at')->where('p.stock_mode','variant')
            ->selectRaw('COALESCE(SUM(CASE WHEN v.cost_price IS NOT NULL THEN v.stock_quantity*v.cost_price ELSE 0 END),0) AS known_value, COALESCE(SUM(CASE WHEN v.cost_price IS NULL THEN v.stock_quantity ELSE 0 END),0) AS unknown_units')->first();
        $payload=['valuation'=>['known_value'=>(string)$costs->known_value,'unknown_units'=>(int)$costs->unknown_units],'rows'=>$rows,'meta'=>['current_page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()],
            'selected'=>$selected,'variants'=>$variants,'filters'=>['q'=>$data['q']??'','product_id'=>$data['product_id']??null],
            'as_of'=>now()->toISOString(),'enabled'=>\App\Services\VariantStock::enabled()];
        return Inertia::render('Inventory/Variants',$payload);
    }

    public function export(Request $request)
    {
        $u=$request->user();abort_unless($u->checkPermissionTo('view_inventory','web'),403);
        $query=ProductVariant::whereHas('product',fn($p)=>$p->where('store_id',$u->store_id)->where('stock_mode','variant'))
            ->with('product:id,name,store_id,stock_mode')->orderBy('id');
        // Explicit bounded export; do not silently truncate rows.
        abort_if((clone $query)->count()>5000,422,'Ekspor dibatasi 5.000 varian; gunakan laporan database terotorisasi.');
        $rows=$query->limit(5001)->get();
        abort_if($rows->count()>5000,422,'Ekspor melebihi batas.');
        return response()->streamDownload(function()use($rows){
            $out=fopen('php://output','w');
            fputcsv($out,['product_id','product','variant_id','variant','sku','stock','revision','latest_cost','active'],',','"','');
            foreach($rows as $v){
                $text=static function($value): string{
                    $s=(string)$value;
                    return preg_match('/\A[\x00-\x20]*[=+\-@]/',$s)||preg_match('/\A[\t\r\n]/',$s)?"'".$s:$s;
                };
                fputcsv($out,[$v->product_id,$text($v->product?->name),$v->id,$text($v->name),$text($v->sku),
                    $v->stock_quantity,$v->stock_revision,$v->cost_price??'',(int)$v->is_active],',','"','');
            }
            fclose($out);
        },'wepos-variant-stock.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'no-store, private']);
    }
}
