<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CatalogRevision;
use App\Services\OrderException;
use App\Services\PosWriteGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CatalogAdminController
{
    public function index(Request $request): JsonResponse
    {
        $u=$request->user();
        abort_unless($u->checkPermissionTo('view_products','web'),403);
        $input=$request->validate(['q'=>['nullable','string','max:80'],'page'=>['sometimes','integer','min:1','max:10000']]);
        $page=Product::where('store_id',$u->store_id)
            ->when(!empty($input['q']),fn($q)=>$q->search($input['q']))
            ->orderBy('name')->orderBy('id')->paginate(30,['*'],'page',$input['page']??1);
        return $this->json(['data'=>$page->getCollection()->map(fn($p)=>$this->project($p))->values(),
            'meta'=>['current_page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()],
            'categories'=>Category::where('store_id',$u->store_id)->active()->ordered()->get(['id','name']),
            'can_create'=>$this->enabled()&&$u->checkPermissionTo('create_products','web'),
            'can_edit'=>$this->enabled()&&$u->checkPermissionTo('edit_products','web'),
            'can_archive'=>$this->enabled()&&$u->checkPermissionTo('delete_products','web')]);
    }

    public function create(Request $request): JsonResponse
    {
        $data=$this->fields($request);
        return $this->mutate($request,'create_products',function(User $u) use ($data) {
            $this->validateScope($u,$data);
            // SKU is mandatory for this client; never automatically retry a create.
            $product=Product::create($data+['store_id'=>$u->store_id,'stock_quantity'=>0,'track_stock'=>true]);
            $this->audit($u,$product,'created');
            return $this->project($product->fresh());
        },201);
    }

    public function update(Request $request,int $id): JsonResponse
    {
        $data=$this->fields($request);
        $revision=$request->validate(['revision'=>['required','regex:/\A[a-f0-9]{64}\z/']])['revision'];
        return $this->mutate($request,'edit_products',function(User $u) use($data,$revision,$id) {
            $p=$this->locked($u,$id,$revision);
            $this->validateScope($u,$data,$id);
            $p->fill($data)->save();
            $this->audit($u,$p,'updated');
            return $this->project($p->fresh());
        });
    }

    public function archive(Request $request,int $id): JsonResponse
    {
        $revision=$request->validate(['revision'=>['required','regex:/\A[a-f0-9]{64}\z/']])['revision'];
        return $this->mutate($request,'delete_products',function(User $u) use($id,$revision) {
            $p=$this->locked($u,$id,$revision);
            // Preserve references and ledger. Deactivate, never purge.
            $p->update(['is_active'=>false]);
            $this->audit($u,$p,'archived');
            return $this->project($p->fresh());
        });
    }

    public function activate(Request $request,int $id): JsonResponse
    {
        $revision=$request->validate(['revision'=>['required','regex:/\A[a-f0-9]{64}\z/']])['revision'];
        return $this->mutate($request,'edit_products',function(User $u)use($id,$revision){
            $p=$this->locked($u,$id,$revision);
            if($p->category_id!==null&&!Category::where('store_id',$u->store_id)->active()->whereKey($p->category_id)->exists())
                throw new OrderException('Kategori produk tidak aktif.',409);
            if($p->stock_mode==='variant'&&(!$p->track_stock||!$p->variants()->where('is_active',true)->exists()))
                throw new OrderException('Alokasi varian perlu diperiksa.',409);
            $p->update(['is_active'=>true]);$this->audit($u,$p,'activated');
            return $this->project($p->fresh());
        });
    }

    private function fields(Request $request): array
    {
        return $request->validate([
            'name'=>['required','string','max:255'],
            'sku'=>['required','string','max:100'],
            'barcode'=>['present','nullable','string','max:100'],
            'category_id'=>['present','nullable','integer','min:1'],
            'price'=>['required','integer','min:0','max:999999999'],
            'unit'=>['required','string','max:50'],
            'low_stock_threshold'=>['required','integer','min:0','max:2147483647'],
        ]);
    }

    private function validateScope(User $u,array $data,?int $except=null): void
    {
        if ($data['category_id']!==null && !Category::where('store_id',$u->store_id)->active()->whereKey($data['category_id'])->exists()) {
            throw new OrderException('Kategori tidak ditemukan.',422);
        }
        $same=Product::withTrashed()->where('store_id',$u->store_id)
            ->when($except!==null,fn($q)=>$q->where('id','!=',$except))
            ->where(fn($q)=>$q->where('sku',$data['sku'])
                ->when($data['barcode']!==null,fn($q)=>$q->orWhere('barcode',$data['barcode'])))
            ->first();
        if ($same) throw new OrderException('SKU atau barcode sudah digunakan. Periksa katalog.',409);
    }

    private function locked(User $u,int $id,string $revision): Product
    {
        $p=Product::where('store_id',$u->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();
        if (!hash_equals(CatalogRevision::fingerprint($p->getAttributes()),$revision)) {
            throw new OrderException('Data produk berubah. Muat ulang sebelum menyimpan.',409);
        }
        return $p;
    }

    private function mutate(Request $request,string $permission,callable $action,int $status=200): JsonResponse
    {
        $u=$request->user();
        abort_unless($this->enabled() && $u->checkPermissionTo('view_products','web') && $u->checkPermissionTo($permission,'web'),403);
        try {
            $result=DB::transaction(function()use($u,$permission,$action){
                $current=PosWriteGuard::operator($u);
                $store=Store::whereKey($current->store_id)->lockForUpdate()->firstOrFail();
                if (!$store->is_active || $store->currency!=='IDR' || !$current->checkPermissionTo('view_products','web') ||
                    !$current->checkPermissionTo($permission,'web')) throw new OrderException('Akses katalog berubah.',403);
                return $action($current);
            },3);
            return $this->json(['product'=>$result],$status);
        }catch(OrderException $e){
            return $this->json(['message'=>$e->getMessage()],$e->status);
        }
    }

    private function enabled(): bool {return (bool)config('mobile_checkout.catalog_admin_enabled');}
    private function project(Product $p): array
    {
        return $p->only(['id','name','sku','barcode','category_id','price','unit','low_stock_threshold','is_active','stock_quantity','track_stock','has_variants','has_modifiers'])
            +['revision'=>CatalogRevision::fingerprint($p->getAttributes())];
    }
    private function audit(User $u,Product $p,string $action): void
    {
        if (!ActivityLogger::log('product',$action,'Mobile catalog '.$action,$p,[],$u)) {
            throw new OrderException('Audit gagal; perubahan dibatalkan.',503);
        }
    }
    private function json(array $data,int $status=200): JsonResponse
    {return response()->json($data,$status)->header('Cache-Control','no-store, private');}
}
