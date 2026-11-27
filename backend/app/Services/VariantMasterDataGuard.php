<?php
namespace App\Services;

use App\Models\{Modifier,Product};
use Illuminate\Support\Facades\DB;

/** Preserve stored policy feasibility through web/mobile master-data writers, even when pilot is off. */
final class VariantMasterDataGuard
{
    public static function product(Product $p): void
    {
        if(DB::transactionLevel()<1)throw new \LogicException('Policy guard requires transaction');
        $variants=$p->variants()->where(fn($q)=>$q->whereNotNull('modifier_group_ids')->orWhereNotNull('modifier_option_ids'))
            ->orderBy('id')->limit(501)->lockForUpdate()->get();
        if($variants->isEmpty())return;
        if($variants->count()>500)throw new OrderException('Terlalu banyak kebijakan varian untuk perubahan aman.',409);
        $groups=$p->modifiers()->where('modifiers.store_id',$p->store_id)->active()->with(['options'=>fn($q)=>$q->where('is_active',true)])
            ->orderBy('modifiers.id')->limit(101)->get();
        if($groups->count()>100)throw new OrderException('Terlalu banyak grup modifier.',409);
        $attached=$groups->pluck('id')->map(fn($id)=>(int)$id)->all();
        try{
            foreach($variants as $v){
                $ids=VariantModifierPolicy::resolve($attached,$v->modifier_group_ids);
                $shape=$groups->filter(fn($g)=>in_array((int)$g->id,$ids,true))->map(fn($g)=>['id'=>(int)$g->id,
                    'min'=>max((int)$g->min_selections,$g->is_required?1:0),'max'=>(int)$g->max_selections,
                    'options'=>$g->options->pluck('id')->map(fn($id)=>(int)$id)->all()])->values()->all();
                VariantOptionPolicy::resolve($shape,$v->modifier_option_ids);
            }
        }catch(\InvalidArgumentException){throw new OrderException('Perubahan merusak kebijakan modifier varian. Perbarui kebijakan terlebih dahulu.',409);}
    }
    public static function modifier(Modifier $m): void
    {
        if(DB::transactionLevel()<1)throw new \LogicException('Policy guard requires transaction');
        $products=$m->products()->where('products.store_id',$m->store_id)
            ->whereHas('variants',fn($q)=>$q->where(fn($x)=>$x->whereNotNull('modifier_group_ids')->orWhereNotNull('modifier_option_ids')))
            ->orderBy('products.id')->limit(101)->lockForUpdate()->get();
        if($products->count()>100)throw new OrderException('Batas produk terkait terlampaui; perubahan tidak diterapkan.',409);
        foreach($products as $p)self::product($p);
    }
}
