<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A read-only operational projection. Never creates allocations or financial records. */
final class WarehouseControl
{
    public const PAGE_SIZE=30;
    private const SPECS=[
        'locations'=>['view_inventory','locations.sql'],
        'inbound'=>['manage_inventory','inbound.sql'],
        'inbound-lines'=>['manage_inventory','inbound-lines.sql'],
        'stock'=>['view_inventory','stock.sql'],
        'ledger'=>['view_inventory','ledger.sql'],
    ];

    public function modules(User $user): array
    {
        return array_values(array_filter(['locations','inbound','stock'],fn($kind)=>$this->allowed($user,$kind)));
    }

    private function allowed(User $user,string $kind): bool
    {
        return isset(self::SPECS[$kind]) && $user->is_active && $user->store_id>0
            && $user->store?->is_active && $user->checkPermissionTo('view_inventory','web')
            && $user->checkPermissionTo(self::SPECS[$kind][0],'web');
    }

    private function checkSchema(string $kind): void
    {
        $required=match($kind){
            'locations'=>['warehouses'=>['store_id','is_active','is_default'],'purchase_orders'=>['warehouse_id']],
            'inbound'=>['warehouses'=>['store_id','is_active'],'purchase_orders'=>['warehouse_id'],'purchase_order_items'=>['received_quantity']],
            'inbound-lines'=>['purchase_order_items'=>['variant_id','received_quantity'],'products'=>['stock_mode']],
            'stock'=>['products'=>['stock_mode'],'stock_ledgers'=>['quantity_after']],
            'ledger'=>['stock_ledgers'=>['variant_quantity_before','variant_quantity_after','variant_stock_revision']],
        };
        foreach($required as $table=>$columns){
            abort_unless(Schema::hasColumns($table,$columns),409,'Skema belum mendukung laporan ini. Jalankan migrasi terverifikasi.');
        }
    }

    public function listing(User $user,string $kind,array $input): array
    {
        abort_unless(isset(self::SPECS[$kind]),404);
        abort_unless($this->allowed($user,$kind),403);
        $this->checkSchema($kind);
        $scope=(int)$user->store_id;
        $page=(int)($input['page']??1);
        abort_unless($page>=1&&$page<=1000,422);
        $id=(int)($input['id']??0);
        $detail=in_array($kind,['inbound-lines','ledger'],true);
        if($detail){
            $table=$kind==='ledger'?'products':'purchase_orders';
            abort_unless($id>0&&DB::table($table)->where('store_id',$scope)->where('id',$id)->exists(),404);
            $bindings=[$scope,$id];
        }else{
            $search='%'.trim($input['q']??'').'%';
            $bindings=[$scope,$search,$search];
        }
        $sql=file_get_contents(resource_path('sql/warehouse/'.self::SPECS[$kind][1]));
        if($sql===false)throw new \RuntimeException('Warehouse query missing');
        $rows=DB::select($sql,[...$bindings,self::PAGE_SIZE+1,($page-1)*self::PAGE_SIZE]);
        return [
            'module'=>$kind,'rows'=>array_slice($rows,0,self::PAGE_SIZE),'page'=>$page,
            'has_more'=>count($rows)>self::PAGE_SIZE,'as_of'=>now()->toISOString(),
            'read_only'=>true,'location_balances_available'=>false,
            'scope_note'=>'Lokasi hanya metadata tujuan PO; stok dan ledger masih agregat per toko.',
        ];
    }
}
