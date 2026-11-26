<?php
namespace App\Http\Controllers;

use App\Models\{Product,Store};
use App\Services\{ActivityLogger,OrderException,PosWriteGuard,VariantModifierPolicy};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class VariantModifierController extends Controller
{
    public function update(Request $request,int $id,int $variant)
    {
        abort_unless(config('mobile_checkout.variant_modifier_enabled')&&$request->user()->checkPermissionTo('edit_products','web'),403);
        $d=$request->validate(['inherit'=>['required','boolean'],'group_ids'=>['present','array','list','max:100'],
            'group_ids.*'=>['integer','min:1','distinct'],'revision'=>['required','regex:/\A[a-f0-9]{64}\z/']]);
        try{
            $result=DB::transaction(function()use($request,$id,$variant,$d){
                $u=PosWriteGuard::operator($request->user());
                $store=Store::whereKey($u->store_id)->lockForUpdate()->firstOrFail();
                if(!$store->is_active||!$u->checkPermissionTo('edit_products','web'))throw new OrderException('Izin berubah.',403);
                $p=Product::where('store_id',$u->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();
                $v=$p->variants()->whereKey($variant)->where('is_active',true)->lockForUpdate()->firstOrFail();
                if(!hash_equals(VariantModifierPolicy::revision($v->modifier_group_ids),$d['revision']))throw new OrderException('Kebijakan berubah. Muat ulang.',409);
                $attached=$p->modifiers()->where('modifiers.store_id',$u->store_id)->active()->pluck('modifiers.id')->map(fn($x)=>(int)$x)->all();
                try{$ids=$d['inherit']?null:VariantModifierPolicy::resolve($attached,array_map('intval',$d['group_ids']));}
                catch(\InvalidArgumentException){throw new OrderException('Grup modifier tidak terpasang atau tidak aktif.',409);}
                $before=$v->modifier_group_ids;$v->forceFill(['modifier_group_ids'=>$ids])->save();
                if(!ActivityLogger::log('product','variant_modifier_policy','Kebijakan modifier varian',$p,['variant_id'=>$v->id,'before'=>$before,'after'=>$ids],$u))
                    throw new OrderException('Audit gagal.',503);
                return ['modifier_group_ids'=>$ids,'revision'=>VariantModifierPolicy::revision($ids)];
            },3);
            return response()->json($result)->header('Cache-Control','no-store, private');
        }catch(OrderException $e){return response()->json(['message'=>$e->getMessage()],$e->status);}
    }
}
