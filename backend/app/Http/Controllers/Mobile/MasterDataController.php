<?php

namespace App\Http\Controllers\Mobile;

use App\Models\{Category,Customer,Discount,Modifier,ModifierOption,Product,ProductVariant,Store,Supplier,User};
use App\Services\{ActivityLogger,MasterDataRevision,OrderException,PosWriteGuard};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\{JsonResponse,Request};
use Illuminate\Support\Facades\DB;

final class MasterDataController
{
    // Explicit resource allowlist; no caller-selected model, SQL column or assignment.
    private const SPECS=[
        'categories'=>[Category::class,'manage_categories',['name','parent_id','description','position','is_active']],
        'variants'=>[ProductVariant::class,'edit_products',['product_id','name','sku','barcode','price','is_active']],
        'modifiers'=>[Modifier::class,'edit_products',['name','is_required','min_selections','max_selections','is_active']],
        'options'=>[ModifierOption::class,'edit_products',['modifier_id','name','price','position','is_default','is_active']],
        'vouchers'=>[Discount::class,'manage_settings',['name','code','type','value','min_order','max_discount','start_date','end_date','usage_limit','is_active']],
        'customers'=>[Customer::class,'manage_customers',['name','phone','email','address']],
        'suppliers'=>[Supplier::class,'manage_inventory',['name','contact_person','phone','email','address','category','status']],
    ];

    public function modules(Request $request): JsonResponse
    {
        $u=$request->user();
        return $this->json(['modules'=>array_values(array_filter(array_keys(self::SPECS),fn($k)=>$this->allowed($u,$k))),
            'writes_enabled'=>$this->enabled()]);
    }

    public function index(Request $request,string $kind): JsonResponse
    {
        $u=$request->user();$this->authorizeKind($u,$kind);
        $in=$request->validate(['q'=>['nullable','string','max:80'],'page'=>['sometimes','integer','min:1','max:10000']]);
        $page=$this->query($kind,$u->store_id)
            ->when(!empty($in['q']),fn($q)=>$q->where('name','like','%'.$in['q'].'%'))
            ->orderBy('name')->orderBy('id')->paginate(30,['*'],'page',$in['page']??1);
        return $this->json(['data'=>$page->getCollection()->map(fn($m)=>$this->project($kind,$u,$m))->values(),
            'meta'=>['current_page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()],
            'writes_enabled'=>$this->enabled()]);
    }

    public function save(Request $request,string $kind,?int $id=null): JsonResponse
    {
        $this->authorizeKind($request->user(),$kind);
        $data=$request->validate($this->rules($kind));
        $revision=$id===null?null:$request->validate(['revision'=>['required','regex:/\A[a-f0-9]{64}\z/']])['revision'];
        return $this->mutate($request,$kind,function(User $u)use($kind,$id,$data,$revision){
            $model=$id===null?null:$this->locked($kind,$u,$id,$revision);
            $this->validateRelations($kind,$u,$data,$model);
            if($model===null){
                $class=self::SPECS[$kind][0];
                $model=new $class;
                if(!in_array($kind,['variants','options'],true))$model->store_id=$u->store_id;
            }
            $model->fill($data)->save();
            $this->guardPolicies($kind,$model);
            if($kind==='variants')$this->syncVariantFlag((int)$model->product_id,$u->store_id);
            $this->audit($u,$kind,$model,$id===null?'created':'updated');
            return $this->project($kind,$u,$model->fresh());
        },$id===null?201:200);
    }

    public function state(Request $request,string $kind,int $id): JsonResponse
    {
        $this->authorizeKind($request->user(),$kind);
        $data=$request->validate(['revision'=>['required','regex:/\A[a-f0-9]{64}\z/'],'active'=>['required','boolean']]);
        return $this->mutate($request,$kind,function(User $u)use($kind,$id,$data){
            $m=$this->locked($kind,$u,$id,$data['revision']);$active=(bool)$data['active'];
            if($kind==='categories'&&$active&&$m->parent_id!==null&&!Category::where('store_id',$u->store_id)->active()->whereKey($m->parent_id)->exists())
                throw new OrderException('Aktifkan kategori induk terlebih dahulu.',409);
            if($kind==='customers'){
                // Keep purchase/loyalty history. Existing active orders must be resolved.
                if(!$active && \App\Models\Order::where('store_id',$u->store_id)->where('customer_id',$id)->active()->exists())
                    throw new OrderException('Pelanggan memiliki order aktif.',409);
                if($active&&$m->trashed())$m->restore();
                if(!$active&&!$m->trashed())$m->delete();
            }elseif($kind==='suppliers'){
                if(!$active&&$m->purchaseOrders()->whereIn('status',['pending','ordered','partial'])->exists())
                    throw new OrderException('Supplier memiliki PO berjalan.',409);
                $m->update(['status'=>$active?'active':'inactive']);
            }else{
                if($kind==='categories'&&!$active&&($m->children()->active()->exists()||$m->products()->active()->exists()))
                    throw new OrderException('Pindahkan kategori atau produk aktif terlebih dahulu.',409);
                if($kind==='modifiers'&&$active&&$m->options()->where('is_active',true)->count()<max(1,(int)$m->min_selections))
                    throw new OrderException('Tambahkan opsi aktif yang cukup.',409);
                if($kind==='variants'&&!$active&&(int)$m->stock_quantity!==0)
                    throw new OrderException('Varian masih memiliki stok.',409);
                if($kind==='options'&&!$active){
                    $parent=Modifier::where('store_id',$u->store_id)->whereKey($m->modifier_id)->lockForUpdate()->firstOrFail();
                    $remaining=$parent->options()->where('is_active',true)->where('id','!=',$id)->count();
                    if($parent->is_active&&$remaining<max((int)$parent->min_selections,$parent->is_required?1:0))
                        throw new OrderException('Jumlah opsi aktif kurang dari minimum modifier.',409);
                }
                $m->update(['is_active'=>$active]);
                if($kind==='variants')$this->syncVariantFlag((int)$m->product_id,$u->store_id);
            }
            $this->guardPolicies($kind,$m);
            $this->audit($u,$kind,$m,$active?'activated':'archived');
            return $this->project($kind,$u,$m);
        });
    }

    public function attach(Request $request,int $id): JsonResponse
    {
        $data=$request->validate(['modifier_ids'=>['present','array','list','max:50'],
            'modifier_ids.*'=>['integer','distinct','min:1'],'revision'=>['required','regex:/\A[a-f0-9]{64}\z/']]);
        return $this->mutate($request,'modifiers',function(User $u)use($id,$data){
            $p=Product::where('store_id',$u->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();
            $current=$p->modifiers()->orderBy('modifiers.id')->pluck('modifiers.id')->map(fn($v)=>(int)$v)->all();
            if(!hash_equals(MasterDataRevision::hash('attachments',$u->store_id,$id,['ids'=>$current]),$data['revision']))
                throw new OrderException('Relasi produk berubah.',409);
            $ids=Modifier::where('store_id',$u->store_id)->active()->whereIn('id',$data['modifier_ids'])->orderBy('id')->lockForUpdate()->pluck('id')->all();
            if(count($ids)!==count($data['modifier_ids']))throw new OrderException('Modifier tidak valid.');
            $p->modifiers()->sync($ids);\App\Services\VariantMasterDataGuard::product($p);$p->update(['has_modifiers'=>count($ids)>0]);
            $this->audit($u,'attachments',$p,'updated');
            return ['id'=>$id,'modifier_ids'=>$ids,'revision'=>MasterDataRevision::hash('attachments',$u->store_id,$id,['ids'=>array_map('intval',$ids)])];
        });
    }

    public function attachments(Request $request,int $id): JsonResponse
    {
        $u=$request->user();$this->authorizeKind($u,'modifiers');
        $p=Product::where('store_id',$u->store_id)->findOrFail($id);
        $ids=$p->modifiers()->orderBy('modifiers.id')->pluck('modifiers.id')->map(fn($v)=>(int)$v)->all();
        $attached=Modifier::where('store_id',$u->store_id)->whereIn('id',$ids)->orderBy('id')->get(['id','name','is_active','is_required']);
        return $this->json(['id'=>$id,'name'=>$p->name,'modifier_ids'=>$ids,'attached'=>$attached,
            'writes_enabled'=>$this->enabled(),'revision'=>MasterDataRevision::hash('attachments',$u->store_id,$id,['ids'=>$ids])]);
    }

    private function rules(string $kind): array
    {
        $name=['required','string','max:255'];$active=['required','boolean'];
        $nullableId=['present','nullable','integer','min:1'];$price=['required','integer','min:0','max:999999999'];
        $short=['present','nullable','string','max:100'];$text=['present','nullable','string','max:2000'];
        return match($kind){
            'categories'=>['name'=>$name,'parent_id'=>$nullableId,'description'=>$text,'position'=>['required','integer','min:0','max:100000'],'is_active'=>$active],
            'variants'=>['product_id'=>['required','integer','min:1'],'name'=>$name,'sku'=>$short,'barcode'=>$short,'price'=>$price,'is_active'=>$active],
            'modifiers'=>['name'=>$name,'is_required'=>$active,'min_selections'=>['required','integer','min:0','max:30'],'max_selections'=>['required','integer','min:1','max:30','gte:min_selections'],'is_active'=>$active],
            'options'=>['modifier_id'=>['required','integer','min:1'],'name'=>$name,'price'=>$price,'position'=>['required','integer','min:0','max:100000'],'is_default'=>$active,'is_active'=>$active],
            'vouchers'=>['name'=>$name,'code'=>['required','string','max:50','regex:/\A[A-Za-z0-9_-]+\z/'],'type'=>['required','in:percentage,fixed'],'value'=>$price,'min_order'=>$price,'max_discount'=>['present','nullable','integer','min:0','max:999999999'],'start_date'=>['present','nullable','date_format:Y-m-d'],'end_date'=>['present','nullable','date_format:Y-m-d'],'usage_limit'=>$nullableId,'is_active'=>$active],
            'customers'=>['name'=>$name,'phone'=>$short,'email'=>['present','nullable','email','max:255'],'address'=>$text],
            'suppliers'=>['name'=>$name,'contact_person'=>$short,'phone'=>['required','string','max:20'],'email'=>['present','nullable','email','max:255'],'address'=>$text,'category'=>$short,'status'=>['required','in:active,inactive']],
        };
    }

    private function validateRelations(string $kind,User $u,array &$data,?Model $model): void
    {
        $id=$model?->id;
        if($kind==='categories'){
            $parent=$data['parent_id'];$seen=$id===null?[]:[(int)$id=>true];
            while($parent!==null){
                if(isset($seen[(int)$parent])||count($seen)>=100)throw new OrderException('Siklus atau kedalaman kategori tidak valid.');
                $seen[(int)$parent]=true;
                $p=Category::where('store_id',$u->store_id)->active()->whereKey($parent)->lockForUpdate()->first();
                if(!$p)throw new OrderException('Kategori induk tidak ditemukan.');
                $parent=$p->parent_id;
            }
            if($model&&$model->is_active!==(bool)$data['is_active'])throw new OrderException('Gunakan tindakan status terpisah.');
        }
        if(in_array($kind,['variants','options'],true)){
            $key=$kind==='variants'?'product_id':'modifier_id';
            $parentClass=$kind==='variants'?Product::class:Modifier::class;
            if($model&&(int)$model->$key!==(int)$data[$key])throw new OrderException('Induk tidak dapat dipindahkan.');
            if(!$parentClass::where('store_id',$u->store_id)->whereKey($data[$key])->lockForUpdate()->first())
                throw new OrderException('Induk tidak ditemukan.');
            if($model&&$model->is_active!==(bool)$data['is_active'])throw new OrderException('Gunakan tindakan status terpisah.');
        }
        if($kind==='modifiers'){
            $minimum=max((int)$data['min_selections'],$data['is_required']?1:0);
            if($data['max_selections']<$minimum)throw new OrderException('Batas pilihan tidak valid.');
            if($model&&$data['is_active']&&$model->options()->where('is_active',true)->count()<$minimum)
                throw new OrderException('Tambahkan opsi sebelum mengaktifkan modifier.');
            if(!$model&&$data['is_active'])throw new OrderException('Buat modifier nonaktif, tambah opsi, lalu aktifkan.');
            if($model&&$model->is_active!==(bool)$data['is_active'])throw new OrderException('Gunakan tindakan status terpisah.');
        }
        if($kind==='vouchers'){
            if($model&&$model->is_active!==(bool)$data['is_active'])throw new OrderException('Gunakan tindakan status terpisah.');
            $data['code']=strtoupper($data['code']);
            if($data['type']==='percentage'&&$data['value']>100)throw new OrderException('Diskon persen maksimal 100.');
            if($data['start_date']&&$data['end_date']&&$data['end_date']<$data['start_date'])throw new OrderException('Rentang tanggal tidak valid.');
            if($model&&$data['usage_limit']!==null&&$data['usage_limit']<$model->usage_count)throw new OrderException('Batas lebih kecil dari pemakaian.');
            if(Discount::where('code',$data['code'])->when($id!==null,fn($q)=>$q->where('id','!=',$id))->exists())
                throw new OrderException('Kode voucher sudah digunakan.',409);
        }
        if($kind==='suppliers'&&$model&&$model->status!==$data['status'])throw new OrderException('Gunakan tindakan status terpisah.');
        if($kind==='customers'&&$model?->trashed())throw new OrderException('Aktifkan pelanggan terlebih dahulu.');
    }

    private function guardPolicies(string $kind,Model $m): void
    {
        if($kind==='modifiers')\App\Services\VariantMasterDataGuard::modifier($m);
        elseif($kind==='options')\App\Services\VariantMasterDataGuard::modifier($m->modifier()->firstOrFail());
        elseif($kind==='variants')\App\Services\VariantMasterDataGuard::product($m->product()->lockForUpdate()->firstOrFail());
    }

    private function syncVariantFlag(int $id,int $store): void
    {
        $p=Product::where('store_id',$store)->whereKey($id)->lockForUpdate()->firstOrFail();
        $p->update(['has_variants'=>$p->variants()->where('is_active',true)->exists()]);
    }

    private function query(string $kind,int $store)
    {
        $class=self::SPECS[$kind][0];
        return match($kind){
            'variants'=>$class::whereHas('product',fn($q)=>$q->where('store_id',$store)),
            'options'=>$class::whereHas('modifier',fn($q)=>$q->where('store_id',$store)),
            'customers'=>$class::withTrashed()->where('store_id',$store),
            default=>$class::where('store_id',$store),
        };
    }

    private function project(string $kind,User $u,Model $m): array
    {
        $fields=$m->only(self::SPECS[$kind][2]);
        foreach(['start_date','end_date'] as $k)if(isset($fields[$k]))$fields[$k]=$m->$k->toDateString();
        $active=match($kind){'customers'=>!$m->trashed(),'suppliers'=>$m->status==='active',default=>(bool)$m->is_active};
        return ['id'=>$m->id,'fields'=>$fields,'active'=>$active,
            'revision'=>MasterDataRevision::hash($kind,$u->store_id,$m->id,$fields+['_active'=>$active])];
    }

    private function locked(string $kind,User $u,int $id,string $revision): Model
    {
        $m=$this->query($kind,$u->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();
        if(!hash_equals($this->project($kind,$u,$m)['revision'],$revision))throw new OrderException('Data berubah. Muat ulang.',409);
        return $m;
    }

    private function enabled(): bool {return (bool)config('mobile_checkout.catalog_admin_enabled');}
    private function allowed(User $u,string $kind): bool
    {
        return isset(self::SPECS[$kind])&&$u->checkPermissionTo(self::SPECS[$kind][1],'web')
            &&($kind!=='vouchers'||$u->checkPermissionTo('apply_discount','web'));
    }
    private function authorizeKind(User $u,string $kind): void
    {
        abort_unless(isset(self::SPECS[$kind]),404);
        abort_unless($this->allowed($u,$kind),403);
    }
    private function mutate(Request $request,string $kind,callable $fn,int $status=200): JsonResponse
    {
        abort_unless($this->enabled(),403);
        $this->authorizeKind($request->user(),$kind);
        try{
            $row=DB::transaction(function()use($request,$kind,$fn){
                $u=PosWriteGuard::operator($request->user());
                $store=Store::whereKey($u->store_id)->lockForUpdate()->firstOrFail();
                if(!$store->is_active||$store->currency!=='IDR'||!$this->allowed($u,$kind))throw new OrderException('Akses berubah.',403);
                return $fn($u);
            },3);
            return $this->json(['record'=>$row],$status);
        }catch(OrderException $e){return $this->json(['message'=>$e->getMessage()],$e->status);}
    }
    private function audit(User $u,string $kind,Model $m,string $action): void
    {
        if(!ActivityLogger::log('master_data',$action,$kind.' '.$action,$m,[],$u))throw new OrderException('Audit gagal.',503);
    }
    private function json(array $data,int $status=200): JsonResponse{return response()->json($data,$status)->header('Cache-Control','no-store, private');}
}
