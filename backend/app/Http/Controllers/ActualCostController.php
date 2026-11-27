<?php
namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\{ActualInventoryCost,FinanceAuthorizations,OrderException};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ActualCostController extends Controller
{
    public function preview(Request $request,int $id,ActualInventoryCost $cost)
    {
        $u=$request->user();
        abort_unless(FinanceAuthorizations::canRead($u)&&$u->checkPermissionTo('view_inventory','web'),403);
        $data=$request->validate(['method'=>['required','in:fifo,weighted_average'],'variant_id'=>['nullable','integer','min:1']]);
        $variant=(int)($data['variant_id']??0);
        try{
            $result=DB::transaction(function()use($u,$id,$variant,$data,$cost){
                $p=Product::where('store_id',$u->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();
                if($u->store->currency!=='IDR')throw new OrderException('Pilot valuasi hanya IDR.',409);
                $r=$cost->replay($p,$variant,$data['method']);
                return ['product_id'=>$id,'variant_key'=>$variant,'method'=>$r['method'],'stock'=>$r['stock'],
                    'value_minor'=>$r['value_minor'],'event_count'=>count($r['events']),'history_digest'=>$r['digest'],
                    'preview_only'=>true,'gl_posted'=>false];
            });
            return response()->json($result)->header('Cache-Control','no-store, private');
        }catch(OrderException $e){return response()->json(['message'=>$e->getMessage()],$e->status)->header('Cache-Control','no-store, private');}
    }
}
