<?php
namespace App\Http\Controllers;

use App\Models\{Product,Store};
use App\Services\{ActivityLogger,OrderException,PosWriteGuard,VariantModifierPolicy,VariantOptionPolicy};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class VariantModifierController extends Controller
{
    public function update(Request $request,int $id,int $variant)
    {
        abort_unless(config('mobile_checkout.variant_modifier_enabled')&&$request->user()->checkPermissionTo('edit_products','web'),403);
        $d=$request->validate(['inherit'=>['required','boolean'],'group_ids'=>['present','array','list','max:100'],
            'group_ids.*'=>['integer','min:1','distinct'],'inherit_options'=>['sometimes','boolean'],'option_ids'=>['required_with:inherit_options','array','list','max:1000'],'option_ids.*'=>['integer','min:1','distinct'],'revision'=>['required','regex:/\A[a-f0-9]{64}\z/']]);
        try{
            $result=DB::transaction(function()use($request,$id,$variant,$d){
                $u=PosWriteGuard::operator($request->user());
                $store=Store::whereKey($u->store_id)->lockForUpdate()->firstOrFail();
                if(!$store->is_active||!$u->checkPermissionTo('edit_products','web'))throw new OrderException('Izin berubah.',403);
                $p=Product::where('store_id',$u->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();
                $v=$p->variants()->whereKey($variant)->where('is_active',true)->lockForUpdate()->firstOrFail();
                if(!hash_equals(VariantOptionPolicy::revision($v->modifier_group_ids,$v->modifier_option_ids),$d['revision']))throw new OrderException('Kebijakan berubah. Muat ulang.',409);
                $attached=$p->modifiers()->where('modifiers.store_id',$u->store_id)->active()->pluck('modifiers.id')->map(fn($x)=>(int)$x)->all();
                try{$ids=$d['inherit']?null:VariantModifierPolicy::resolve($attached,array_map('intval',$d['group_ids']));}
                catch(\InvalidArgumentException){throw new OrderException('Grup modifier tidak terpasang atau tidak aktif.',409);}
                $opts=array_key_exists('inherit_options',$d)?($d['inherit_options']?null:array_map('intval',$d['option_ids']??[])):$v->modifier_option_ids;
                if($opts!==null){
                    $effective=VariantModifierPolicy::resolve($attached,$ids);
                    $groups=$p->modifiers()->where('modifiers.store_id',$u->store_id)->whereIn('modifiers.id',$effective)->active()->with(['options'=>fn($q)=>$q->where('is_active',true)])->get();
                    $shape=$groups->map(fn($m)=>['id'=>(int)$m->id,'min'=>max((int)$m->min_selections,$m->is_required?1:0),
                        'max'=>(int)$m->max_selections,'options'=>$m->options->pluck('id')->map(fn($x)=>(int)$x)->all()])->all();
                    try{VariantOptionPolicy::resolve($shape,$opts);}
                    catch(\InvalidArgumentException){throw new OrderException('Opsi tidak aktif, terlepas, atau aturan wajib tidak terpenuhi.',409);}
                    sort($opts,SORT_NUMERIC);
                }
                $before=['groups'=>$v->modifier_group_ids,'options'=>$v->modifier_option_ids];
                $v->forceFill(['modifier_group_ids'=>$ids,'modifier_option_ids'=>$opts])->save();
                if(!ActivityLogger::log('product','variant_modifier_policy','Kebijakan modifier varian',$p,['variant_id'=>$v->id,'before'=>$before,'after'=>['groups'=>$ids,'options'=>$opts]],$u))
                    throw new OrderException('Audit gagal.',503);
                return ['modifier_group_ids'=>$ids,'modifier_option_ids'=>$opts,'revision'=>VariantOptionPolicy::revision($ids,$opts)];
            },3);
            return response()->json($result)->header('Cache-Control','no-store, private');
        }catch(OrderException $e){return response()->json(['message'=>$e->getMessage()],$e->status);}
    }
}
