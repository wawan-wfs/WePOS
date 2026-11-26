<?php

namespace App\Services;

use App\Models\{Product,ProductVariant,OrderItem,PurchaseOrderItem,StockLedger,User,Warehouse};
use Illuminate\Support\Facades\DB;

final class WarehouseStock
{
    private const BALANCES='warehouse_stock_balances';
    private const MOVEMENTS='warehouse_stock_movements';

    public static function enabled(): bool{return (bool)config('mobile_checkout.warehouse_stock_enabled');}

    public function activate(Product $p,User $u,int $location): array
    {
        $this->transaction($p,$u->id);
        if(!self::enabled()||$p->warehouse_tracking||!$p->is_active||!$p->track_stock||$p->stock_quantity!=0||
            !in_array($p->stock_mode,['product','variant'],true)||
            (VariantStock::isVariant($p)&&!VariantStock::enabled())||
            OrderItem::where('product_id',$p->id)->exists()||PurchaseOrderItem::where('product_id',$p->id)->exists()||
            StockLedger::where('product_id',$p->id)->exists())
            throw new OrderException('Aktivasi lokasi hanya untuk produk baru dengan saldo nol dan tanpa histori.',409);
        $variants=$p->variants()->orderBy('id')->limit(501)->lockForUpdate()->get();
        if($variants->count()>500||$variants->contains(fn($v)=>$v->stock_quantity!=0)||
            (VariantStock::isVariant($p)&&!$variants->where('is_active',true)->count()))
            throw new OrderException('Varian sumber tidak memenuhi syarat.',409);
        $this->location($p,$location);
        DB::table('warehouse_stock_profiles')->insert(['product_id'=>$p->id,'store_id'=>$p->store_id,
            'default_warehouse_id'=>$location,'user_id'=>$u->id,'created_at'=>now()]);
        $p->enableWarehouseTracking();
        if(!ActivityLogger::log('warehouse','stock_activated','Aktivasi stok lokasi',$p,['default_warehouse_id'=>$location],$u))
            throw new OrderException('Audit gagal.',503);
        return ['product_id'=>$p->id,'default_warehouse_id'=>$location,'warehouse_tracking'=>true];
    }

    /** Called after aggregate ledger insert, in the same transaction. Existing POS
     * and receipts use the immutable default location; no implicit cross-location sale. */
    public function postDefault(Product $p,int $variant,StockLedger $ledger,int $before,?int $explicitLocation=null,?int $originalLocation=null): void
    {
        if($ledger->reference_type==='order'&&in_array($ledger->type,['sale','refund'],true)){
            if($explicitLocation!==null||$originalLocation!==null)throw new OrderException('Override lokasi order ditolak.',409);
            $order=\App\Models\Order::withTrashed()->where('store_id',$p->store_id)->whereKey($ledger->reference_id)->lockForUpdate()->first();
            if(!$order)throw new OrderException('Order mutasi stok tidak ditemukan.',409);
            if($ledger->type==='sale'){
                try{$routed=WarehouseSalePolicy::sale($order->warehouse_id,(bool)config('mobile_checkout.warehouse_sale_routing_enabled'),(bool)$p->track_stock,(bool)$p->warehouse_tracking);}
                catch(\InvalidArgumentException){throw new OrderException('Rute penjualan tidak valid.',409);}
                if((int)$ledger->quantity>=0)throw new OrderException('Mutasi penjualan tidak valid.',409);
            }else{
                $routed=$this->originalSaleLocation($p,$variant,(int)$order->id,(int)$ledger->quantity,$order->warehouse_id);
            }
        }else{
        try{$routed=ProcurementPolicy::location((bool)$p->warehouse_tracking,(bool)config('mobile_checkout.warehouse_receipt_routing_enabled'),
            $explicitLocation,$originalLocation,(string)$ledger->reference_type,$ledger->type,(int)$ledger->quantity);}
        catch(\InvalidArgumentException){throw new OrderException('Rute mutasi stok tidak valid.',409);}
        }
        if(!$p->warehouse_tracking)return;
        $this->transaction($p,(int)$ledger->user_id);
        if(!self::enabled()&&$ledger->type!=='refund')throw new OrderException('Pilot stok lokasi nonaktif.',409);
        $profile=$this->profile($p);
        $loc=$routed??(int)$profile->default_warehouse_id;
        $this->location($p,$loc,$ledger->type==='refund');
        $this->assertSum($p,$variant,$before);
        $row=$this->balance($p,$variant,$loc);
        $delta=(int)$ledger->quantity;
        try{$next=WarehouseStockMath::change((int)$row->quantity,$delta,(int)$row->revision);}
        catch(\InvalidArgumentException){throw new OrderException('Stok lokasi default tidak cukup atau melampaui batas.',409);}
        $this->updateBalance($row,$next);
        DB::table(self::MOVEMENTS)->insert([
            'store_id'=>$p->store_id,'product_id'=>$p->id,'variant_key'=>$variant,'user_id'=>$ledger->user_id,
            'kind'=>'aggregate','quantity'=>abs($delta),'source_id'=>$delta<0?$loc:null,'destination_id'=>$delta>0?$loc:null,
            'source_before'=>$delta<0?$row->quantity:null,'source_after'=>$delta<0?$next['quantity']:null,
            'source_revision'=>$delta<0?$next['revision']:null,'destination_before'=>$delta>0?$row->quantity:null,
            'destination_after'=>$delta>0?$next['quantity']:null,'destination_revision'=>$delta>0?$next['revision']:null,
            'stock_ledger_id'=>$ledger->id,'reason'=>'Mutasi agregat '.$ledger->type,'created_at'=>now(),
        ]);
        $this->assertSum($p,$variant,$before+$delta);
    }

    public function transfer(Product $p,User $u,array $data): array
    {
        $this->transaction($p,$u->id);
        if(!self::enabled()||!$p->warehouse_tracking||!$p->is_active||!$p->track_stock)
            throw new OrderException('Stok lokasi belum aktif.',409);
        $this->profile($p);
        $variant=(int)($data['variant_id']??0);
        $expected=$this->aggregate($p,$variant);
        $from=(int)$data['source_id'];$to=(int)$data['destination_id'];
        if($from===$to)throw new OrderException('Lokasi asal dan tujuan harus berbeda.');
        // Lock both location records in canonical order before their balance rows.
        foreach([min($from,$to),max($from,$to)] as $id)$this->location($p,$id);
        $this->assertSum($p,$variant,$expected);
        $rows=[];
        foreach([min($from,$to),max($from,$to)] as $id)$rows[$id]=$this->balance($p,$variant,$id);
        $a=$rows[$from];$b=$rows[$to];
        if((int)$a->revision!==(int)$data['source_revision']||(int)$b->revision!==(int)$data['destination_revision'])
            throw new OrderException('Revisi lokasi berubah. Muat ulang saldo.',409);
        try{$next=WarehouseStockMath::transfer((int)$a->quantity,(int)$b->quantity,(int)$data['quantity'],(int)$a->revision,(int)$b->revision);}
        catch(\InvalidArgumentException){throw new OrderException('Kuantitas transfer tidak valid.',409);}
        $this->updateBalance($a,$next['source']);$this->updateBalance($b,$next['destination']);
        $move=DB::table(self::MOVEMENTS)->insertGetId([
            'store_id'=>$p->store_id,'product_id'=>$p->id,'variant_key'=>$variant,'user_id'=>$u->id,'kind'=>'transfer',
            'quantity'=>(int)$data['quantity'],'source_id'=>$from,'destination_id'=>$to,
            'source_before'=>$a->quantity,'source_after'=>$next['source']['quantity'],'source_revision'=>$next['source']['revision'],
            'destination_before'=>$b->quantity,'destination_after'=>$next['destination']['quantity'],'destination_revision'=>$next['destination']['revision'],
            'stock_ledger_id'=>null,'reason'=>$data['reason'],'created_at'=>now(),
        ]);
        $this->assertSum($p,$variant,$expected);
        if(!ActivityLogger::log('warehouse','transferred','Transfer lokasi',$p,['movement_id'=>$move],$u))
            throw new OrderException('Audit gagal.',503);
        return ['movement_id'=>$move,'product_id'=>$p->id,'variant_id'=>$variant?:null,'aggregate'=>$expected]+$next;
    }

    public function assertDefaultAvailable(Product $p,array $variants,bool $lock,?int $warehouseId=null): void
    {
        if(!$p->warehouse_tracking)return;
        if(!self::enabled())throw new OrderException('Pilot stok lokasi nonaktif.',409);
        $profile=DB::table('warehouse_stock_profiles')->where('store_id',$p->store_id)->where('product_id',$p->id)->when($lock,fn($q)=>$q->lockForUpdate())->first();
        if(!$profile)throw new OrderException('Profil lokasi hilang.',409);
        $location=$warehouseId??(int)$profile->default_warehouse_id;
        if(!Warehouse::where('store_id',$p->store_id)->whereKey($location)->where('is_active',true)->exists())throw new OrderException('Lokasi penjualan tidak aktif.',409);
        $needed=VariantStock::isVariant($p)?$variants:[0=>array_sum($variants)];
        foreach($needed as $variant=>$qty){
            $row=DB::table(self::BALANCES)->where('store_id',$p->store_id)->where('product_id',$p->id)
                ->where('variant_key',$variant)->where('warehouse_id',$location)->when($lock,fn($q)=>$q->lockForUpdate())->first();
            if(!$row||$row->quantity<$qty)throw new OrderException('Stok lokasi penjualan tidak mencukupi.',422);
        }
    }

    /** The original sale ledger is authoritative, even after routing is disabled. */
    private function originalSaleLocation(Product $p,int $variant,int $orderId,int $quantity,?int $route): int
    {
        $rows=StockLedger::query()->from('stock_ledgers as s')
            ->leftJoin(self::MOVEMENTS.' as m',function($join){
                $join->on('m.stock_ledger_id','=','s.id')->on('m.store_id','=','s.store_id')->on('m.product_id','=','s.product_id');
            })
            ->where('s.store_id',$p->store_id)->where('s.product_id',$p->id)
            ->where('s.reference_type','order')->where('s.reference_id',$orderId)->where('s.type','sale')
            ->when($variant===0,fn($q)=>$q->whereNull('s.variant_id'),fn($q)=>$q->where('s.variant_id',$variant))
            ->limit(2)->get(['s.quantity as sale_quantity','m.source_id','m.destination_id','m.kind','m.quantity','m.variant_key']);
        if($rows->contains(fn($r)=>$r->variant_key===null||(int)$r->variant_key!==$variant))
            throw new OrderException('Varian bukti lokasi penjualan tidak valid.',409);
        try{return WarehouseSalePolicy::reversal($rows->map(fn($r)=>$r->getAttributes())->all(),$quantity,$route);}
        catch(\InvalidArgumentException){throw new OrderException('Bukti lokasi penjualan tidak konsisten; rekonsiliasi diperlukan.',409);}
    }

    public function aggregate(Product $p,int $variant): int
    {
        if(VariantStock::isVariant($p)){
            $v=$p->variants()->whereKey($variant)->lockForUpdate()->first();
            if(!$v||!$v->is_active)throw new OrderException('Varian tidak tersedia.',409);
            return (int)$v->stock_quantity;
        }
        if($variant!==0)throw new OrderException('Produk mode biasa tidak memiliki saldo varian.',409);
        return (int)$p->stock_quantity;
    }

    private function profile(Product $p): object
    {
        $row=DB::table('warehouse_stock_profiles')->where('store_id',$p->store_id)->where('product_id',$p->id)->lockForUpdate()->first();
        if(!$row)throw new OrderException('Profil lokasi hilang; rekonsiliasi diperlukan.',409);
        return $row;
    }

    private function location(Product $p,int $id,bool $allowInactive=false): void
    {
        if(!Warehouse::where('store_id',$p->store_id)->whereKey($id)->when(!$allowInactive,fn($q)=>$q->where('is_active',true))->lockForUpdate()->first())
            throw new OrderException('Lokasi tidak valid.',409);
    }

    private function assertSum(Product $p,int $variant,int $expected): void
    {
        $rows=DB::table(self::BALANCES)->where('product_id',$p->id)->where('variant_key',$variant)->orderBy('warehouse_id')->lockForUpdate()->get();
        if($expected<0||$rows->contains(fn($r)=>(int)$r->store_id!==(int)$p->store_id||$r->quantity<0)||
            (int)$rows->sum('quantity')!==$expected)throw new OrderException('Saldo lokasi tidak seimbang.',409);
    }

    private function balance(Product $p,int $variant,int $id): object
    {
        $scope=['product_id'=>$p->id,'variant_key'=>$variant,'warehouse_id'=>$id];
        DB::table(self::BALANCES)->insertOrIgnore($scope+['store_id'=>$p->store_id,'quantity'=>0,'revision'=>0]);
        $row=DB::table(self::BALANCES)->where($scope)->lockForUpdate()->first();
        if(!$row||(int)$row->store_id!==(int)$p->store_id)throw new OrderException('Scope lokasi tidak konsisten.',409);
        return $row;
    }

    private function updateBalance(object $row,array $next): void
    {
        if(DB::table(self::BALANCES)->where('id',$row->id)->where('revision',$row->revision)->update($next)!==1)
            throw new OrderException('Saldo lokasi berubah.',409);
    }

    private function transaction(Product $p,int $actor): void
    {
        if(DB::transactionLevel()<1||$actor<1)throw new \LogicException('Warehouse stock requires locked transaction');
        // Caller locks product; check persisted scope and stock mode.
        $fresh=Product::where('store_id',$p->store_id)->whereKey($p->id)->lockForUpdate()->first();
        if(!$fresh||$fresh->stock_mode!==$p->stock_mode||(bool)$fresh->warehouse_tracking!==(bool)$p->warehouse_tracking||!User::where('store_id',$p->store_id)->whereKey($actor)->where('is_active',true)->exists())
            throw new OrderException('Scope stok lokasi berubah.',409);
    }
}
