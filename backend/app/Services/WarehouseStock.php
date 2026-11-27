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

    public function openingPreview(Product $p,User $u): array
    {
        $this->transaction($p,$u->id);
        if(!self::enabled()||!config('mobile_checkout.warehouse_opening_enabled')||$p->warehouse_tracking||
            !$p->is_active||!$p->track_stock||!in_array($p->stock_mode,['product','variant'],true)||
            OrderItem::where('product_id',$p->id)->exists()||PurchaseOrderItem::where('product_id',$p->id)->exists()||
            ($p->stock_mode==='product'&&$p->variants()->where('stock_quantity','!=',0)->exists())||
            DB::table('warehouse_stock_profiles')->where('product_id',$p->id)->exists()||
            DB::table(self::BALANCES)->where('product_id',$p->id)->exists()||
            DB::table(self::MOVEMENTS)->where('product_id',$p->id)->exists())
            throw new OrderException('Alokasi historis memerlukan ledger penyesuaian lengkap tanpa histori order/PO.',409);
        $rows=StockLedger::where('product_id',$p->id)->orderBy('id')->limit(10001)->lockForUpdate()->get();
        if($rows->contains(fn($r)=>(int)$r->store_id!==(int)$p->store_id||$r->reference_id!==null))
            throw new OrderException('Scope atau referensi ledger tidak valid.',409);
        if($p->stock_mode==='variant'){
            $variants=$p->variants()->orderBy('id')->limit(51)->lockForUpdate()->get();
            if($variants->count()>50||$variants->contains(fn($v)=>!$v->is_active&&(int)$v->stock_quantity!==0))
                throw new OrderException('Varian nonaktif bersaldo atau batas varian terlampaui.',409);
            $states=[];$view=[];
            foreach($variants as $v){
                $states[(int)$v->id]=['quantity'=>(int)$v->stock_quantity,'revision'=>(int)$v->stock_revision];
                if((int)$v->stock_quantity>0)$view[]=['id'=>(int)$v->id,'name'=>$v->name,'quantity'=>(int)$v->stock_quantity];
            }
            $history=$rows->map(fn($r)=>['id'=>(int)$r->id,'variant'=>(int)$r->variant_id,'delta'=>(int)$r->quantity,
                'before'=>(int)$r->quantity_before,'after'=>(int)$r->quantity_after,'type'=>$r->type,'reference'=>$r->reference_type,
                'variant_before'=>$r->variant_quantity_before===null?null:(int)$r->variant_quantity_before,
                'variant_after'=>$r->variant_quantity_after===null?null:(int)$r->variant_quantity_after,
                'revision'=>$r->variant_stock_revision===null?null:(int)$r->variant_stock_revision])->all();
            try{$digest=WarehouseVariantOpeningPolicy::history($history,$states,(int)$p->stock_quantity);}
            catch(\InvalidArgumentException){throw new OrderException('Rantai saldo varian historis tidak terbukti.',409);}
            return ['product_id'=>(int)$p->id,'stock'=>(int)$p->stock_quantity,'history_digest'=>$digest,
                'last_ledger_id'=>(int)$rows->last()->id,'preview_only'=>true,'stock_mode'=>'variant','variants'=>$view];
        }
        $history=$rows->map(fn($r)=>['id'=>(int)$r->id,'before'=>(int)$r->quantity_before,'delta'=>(int)$r->quantity,
            'after'=>(int)$r->quantity_after,'type'=>$r->type,'reference'=>$r->reference_type,'variant'=>$r->variant_id])->all();
        try{$digest=WarehouseOpeningPolicy::history($history,(int)$p->stock_quantity);}
        catch(\InvalidArgumentException){throw new OrderException('Rantai saldo historis tidak terbukti.',409);}
        return ['product_id'=>(int)$p->id,'stock'=>(int)$p->stock_quantity,'history_digest'=>$digest,
            'last_ledger_id'=>(int)$rows->last()->id,'preview_only'=>true];
    }

    public function opening(Product $p,User $u,array $data): array
    {
        $plan=$this->openingPreview($p,$u);
        if($plan['stock']!==$data['expected_stock']||!hash_equals($plan['history_digest'],$data['history_digest'])||trim($data['reason'])==='')
            throw new OrderException('Bukti historis berubah. Muat ulang dan hitung fisik.',409);
        $variantMode=($plan['stock_mode']??'product')==='variant';
        $expected=$variantMode?array_column($plan['variants'],'quantity','id'):[0=>$plan['stock']];
        try{
            if($variantMode)$allocation=WarehouseVariantOpeningPolicy::allocation($expected,$data['allocations']);
            else{
                foreach($data['allocations'] as $row)if(isset($row['variant_id']))throw new \InvalidArgumentException('Product opening cannot specify variant');
                $allocation=[0=>WarehouseOpeningPolicy::allocation($plan['stock'],$data['default_warehouse_id'],$data['allocations'])];
            }
        }catch(\InvalidArgumentException){throw new OrderException('Jumlah alokasi tidak sama dengan stok sumber per varian.',409);}
        return $this->applyOpening($p,$u,$data,$plan,$allocation,$expected,$variantMode);
    }

    public function historicalSalesOpening(Product $p,User $u,array $r,object $a): array
    {
        $this->transaction($p,$u->id);
        if($a->state!=='approved'||!in_array($a->kind,['warehouse_history_open','warehouse_history_v2'],true)||(int)$a->subject_id!==(int)$p->id||
            (int)$a->store_id!==(int)$p->store_id||$p->warehouse_tracking)throw new OrderException('Scope pembukaan historis tidak valid.',409);
        return $this->applyOpening($p,$u,['default_warehouse_id'=>(int)$a->warehouse_default_id,'reason'=>$a->reason],
            ['stock'=>$r['stock'],'history_digest'=>$r['digest'],'last_ledger_id'=>$r['last_ledger_id']],$a->kind==='warehouse_history_v2'?$r['allocation']:[0=>$r['allocation']],$a->kind==='warehouse_history_v2'?$r['expected']:[0=>$r['stock']],$r['variant_mode']??false);
    }

    private function applyOpening(Product $p,User $u,array $data,array $plan,array $allocation,array $expected,bool $variantMode): array
    {
        $locations=[$data['default_warehouse_id']];
        foreach($allocation as $cells)$locations=array_merge($locations,array_keys($cells));
        $locations=array_unique($locations);sort($locations,SORT_NUMERIC);
        foreach($locations as $id)$this->location($p,(int)$id);
        DB::table('warehouse_stock_profiles')->insert(['product_id'=>$p->id,'store_id'=>$p->store_id,
            'default_warehouse_id'=>$data['default_warehouse_id'],'user_id'=>$u->id,'created_at'=>now()]);
        $p->enableWarehouseTracking();
        $evidence=[];
        foreach($allocation as $variant=>$cells)foreach($cells as $id=>$qty){
            $row=$this->balance($p,(int)$variant,$id);
            $next=WarehouseStockMath::change(0,$qty,0);$this->updateBalance($row,$next);
            $movement=DB::table(self::MOVEMENTS)->insertGetId(['store_id'=>$p->store_id,'product_id'=>$p->id,'variant_key'=>$variant,
                'user_id'=>$u->id,'kind'=>'opening','quantity'=>$qty,'source_id'=>null,'destination_id'=>$id,
                'destination_before'=>0,'destination_after'=>$qty,'destination_revision'=>1,'stock_ledger_id'=>null,
                'reason'=>'Alokasi pembukaan historis','created_at'=>now()]);
            $evidence[]=['warehouse_id'=>$id,'quantity'=>$qty,'movement_id'=>$movement]+($variantMode?['variant_id'=>$variant]:[]);
        }
        foreach($expected as $variant=>$qty)$this->assertSum($p,(int)$variant,$qty);
        $id=DB::table('warehouse_opening_evidence')->insertGetId(['store_id'=>$p->store_id,'product_id'=>$p->id,'user_id'=>$u->id,
            'default_warehouse_id'=>$data['default_warehouse_id'],'stock'=>$plan['stock'],'history_digest'=>$plan['history_digest'],
            'last_ledger_id'=>$plan['last_ledger_id'],'allocation'=>json_encode($evidence,JSON_THROW_ON_ERROR),'reason'=>$data['reason'],'created_at'=>now()]);
        if(!ActivityLogger::log('warehouse','historical_opening','Alokasi saldo lama',$p,['opening_id'=>$id],$u))throw new OrderException('Audit gagal.',503);
        return ['opening_id'=>$id,'product_id'=>$p->id,'stock'=>$plan['stock'],'allocations'=>$evidence,'warehouse_tracking'=>true];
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
        if($rows->count()===1&&$rows->first()->variant_key===null&&(int)$rows->first()->sale_quantity===-$quantity){
            $loc=app(WarehouseHistoricalSales::class)->originalLocation($p,$orderId,$quantity,$variant);
            if($route!==null&&$loc!==$route)throw new OrderException('Lokasi order berbeda dari bukti asli.',409);
            return $loc;
        }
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
