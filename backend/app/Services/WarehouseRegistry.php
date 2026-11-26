<?php

namespace App\Services;

use App\Models\{Store,User,Warehouse};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Metadata only. Never assigns PO destinations, stock or default warehouse. */
final class WarehouseRegistry
{
    public function allowed(User $u): bool
    {
        return $u->is_active && (int)$u->store_id>0
            && $u->store?->is_active && $u->checkPermissionTo('view_inventory','web') && $u->checkPermissionTo('manage_inventory','web');
    }

    public function enabled(): bool
    {
        return (bool)config('mobile_checkout.warehouse_registry_enabled');
    }

    private function checkSchema(): void
    {
        abort_unless(Schema::hasColumns('warehouses',['id','store_id','name','code','address','is_active','is_default','created_at','updated_at'])
            && Schema::hasColumns('purchase_orders',['warehouse_id','store_id','status']),409,'Skema registry belum tersedia.');
    }

    private function revision(Warehouse $w): string
    {
        return MasterDataRevision::hash('warehouse',(int)$w->store_id,(int)$w->id,[
            'name'=>$w->name,'code'=>$w->code,'address'=>$w->address,
            'is_active'=>$w->is_active,'is_default'=>$w->is_default,
            'updated_at'=>$w->getRawOriginal('updated_at'),
        ]);
    }

    private function project(Warehouse $w): array
    {
        return $w->only(['id','name','code','address','is_active','is_default'])+['revision'=>$this->revision($w)];
    }

    public function index(User $u,array $input): array
    {
        abort_unless($this->allowed($u),403);
        $this->checkSchema();
        $page=(int)($input['page']??1);
        $q=trim($input['q']??'');
        $rows=Warehouse::where('store_id',$u->store_id)
            ->when($q!=='',fn($query)=>$query->where(fn($x)=>$x->where('name','like','%'.$q.'%')->orWhere('code','like','%'.$q.'%')))
            ->orderBy('name')->orderBy('id')->paginate(30,['*'],'page',$page);
        return ['rows'=>$rows->getCollection()->map(fn($w)=>$this->project($w))->values(),
            'page'=>$rows->currentPage(),'last_page'=>$rows->lastPage(),'total'=>$rows->total(),
            'writes_enabled'=>$this->enabled(),'q'=>$q,'metadata_only'=>true];
    }

    public function save(User $u,?int $id,array $data): array
    {
        return $this->mutate($u,function(User $actor)use($id,$data){
            $name=trim($data['name']);$code=strtoupper(trim($data['code']));
            if($name===''||!preg_match('/\A[A-Z0-9_-]{1,32}\z/',$code))
                throw new OrderException('Nama dan kode lokasi tidak valid.',422);
            $w=$id===null?new Warehouse:$this->locked($actor,$id,$data['revision']);
            if($id===null){
                $w->store_id=$actor->store_id;$w->is_default=false;$w->is_active=true;
            }
            if(Warehouse::where('store_id',$actor->store_id)->whereRaw('UPPER(code) = ?',[$code])
                ->when($id!==null,fn($q)=>$q->where('id','!=',$id))->exists())
                throw new OrderException('Kode lokasi sudah dipakai, termasuk arsip.',409);
            $w->fill(['name'=>$name,'code'=>$code,'address'=>$data['address']??null])->save();
            $this->audit($actor,$w,$id===null?'created':'updated');
            return $this->project($w->fresh());
        });
    }

    public function state(User $u,int $id,array $data): array
    {
        return $this->mutate($u,function(User $actor)use($id,$data){
            $w=$this->locked($actor,$id,$data['revision']);
            $active=(bool)$data['active'];
            if(!$active && ($w->is_default || DB::table('warehouse_stock_profiles')->where('store_id',$actor->store_id)->where('default_warehouse_id',$id)->exists() || DB::table('warehouse_stock_balances')->where('store_id',$actor->store_id)->where('warehouse_id',$id)->where('quantity','!=',0)->exists() || DB::table('purchase_orders')->where('store_id',$actor->store_id)
                ->where('warehouse_id',$id)->whereIn('status',['draft','pending','ordered','partial'])->exists() || DB::table('orders')->where('store_id',$actor->store_id)->where('warehouse_id',$id)->where('status','!=','cancelled')->whereIn('payment_status',['unpaid','partial'])->exists()))
                throw new OrderException('Lokasi default atau dengan PO terbuka tidak dapat diarsipkan.',409);
            $w->update(['is_active'=>$active]);
            $this->audit($actor,$w,$active?'activated':'archived');
            return $this->project($w->fresh());
        });
    }

    private function locked(User $u,int $id,string $revision): Warehouse
    {
        $w=Warehouse::where('store_id',$u->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();
        if(!hash_equals($this->revision($w),$revision))throw new OrderException('Data lokasi berubah. Muat ulang.',409);
        return $w;
    }

    private function mutate(User $u,callable $fn): array
    {
        abort_unless($this->enabled()&&$this->allowed($u),403);
        $this->checkSchema();
        return DB::transaction(function()use($u,$fn){
            $actor=PosWriteGuard::operator($u);
            $store=Store::whereKey($actor->store_id)->lockForUpdate()->firstOrFail();
            if(!$store->is_active||!$this->allowed($actor))throw new OrderException('Akses berubah.',403);
            return $fn($actor);
        },3);
    }

    private function audit(User $actor,Warehouse $w,string $action): void
    {
        if(!ActivityLogger::log('warehouse',$action,'Metadata lokasi '.$action,$w,[],$actor))
            throw new OrderException('Audit gagal; perubahan dibatalkan.',503);
    }
}
