<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Shared store-serialized master-data invariants. Never rewrite posted evidence. */
final class MasterDataIntegrity
{
    public static function lock(User $actor,string $permission): User
    {
        $u=PosWriteGuard::operator($actor);
        $s=Store::whereKey($u->store_id)->lockForUpdate()->firstOrFail();
        if(!$s->is_active||!$u->checkPermissionTo($permission,'web'))throw new OrderException('Akses master data berubah.',403);
        return $u;
    }

    public static function categoryParent(int $store,?int $id,?int $parent): void
    {
        $seen=$id===null?[]:[$id=>true];
        while($parent!==null){
            if(isset($seen[$parent])||count($seen)>=100)throw new OrderException('Siklus atau kedalaman kategori tidak valid.',409);
            $seen[$parent]=true;
            $p=Category::where('store_id',$store)->active()->whereKey($parent)->lockForUpdate()->first();
            if(!$p)throw new OrderException('Kategori induk tidak aktif atau tidak ditemukan.',409);
            $parent=$p->parent_id===null?null:(int)$p->parent_id;
        }
    }

    public static function categoryArchive(Category $c): void
    {
        if($c->children()->active()->exists()||$c->products()->active()->exists())
            throw new OrderException('Pindahkan kategori atau produk aktif terlebih dahulu.',409);
    }

    public static function customerArchive(User $u,Customer $c): void
    {
        if($c->orders()->where('store_id',$u->store_id)->active()->exists())
            throw new OrderException('Pelanggan memiliki order aktif.',409);
        $accounts=DB::table('pos_credit_accounts')->where('store_id',$u->store_id)->where('customer_id',$c->id)->limit(1001)->lockForUpdate()->get();
        if($accounts->count()>1000)throw new OrderException('Histori kredit melebihi batas pemeriksaan.',409);
        foreach($accounts as $a)if(app(PosCreditSales::class)->state($a)['outstanding_minor']!==0)
            throw new OrderException('Lunasi piutang POS sebelum mengarsipkan pelanggan.',409);
        $openings=DB::table('receivable_gl_entries')->where('store_id',$u->store_id)->where('customer_id',$c->id)->where('kind','opening')->limit(2)->lockForUpdate()->get();
        if($openings->count()>1)throw new OrderException('Histori saldo awal tidak valid.',409);
        foreach($openings as $r)if(app(ReceivableGl::class)->balance($u,$r)!==0)
            throw new OrderException('Lunasi saldo awal piutang sebelum mengarsipkan pelanggan.',409);
        if(DB::table('finance_authorizations')->where('store_id',$u->store_id)->where('kind','receivable_opening')->where('subject_id',$c->id)->where('state','pending')->exists())
            throw new OrderException('Selesaikan pengajuan saldo awal terlebih dahulu.',409);
    }
}
