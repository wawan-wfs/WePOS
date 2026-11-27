<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CheckoutResolution;
use App\Services\OrderException;
use App\Services\MobileOperationLedger;
use App\Services\OrderService;
use App\Services\VariantStock;
use App\Services\PosWriteGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Explicit pilot only. No non-cash settlement, automatic retries or offline posting. */
final class OperationsWriteController
{
    public function capabilities(Request $request): JsonResponse
    {
        $user=$request->user();
        $enabled=$this->enabled();
        return $this->json([
            'enabled'=>$enabled,
            'epoch'=>$enabled?config('mobile_checkout.epoch'):null,
            'shift'=>$enabled && $this->allows($user,'manage_shifts') && $this->allows($user,'access_pos'),
            'refund_cash'=>$enabled && $this->allows($user,'refund_orders') && $this->allows($user,'access_pos'),
            'stock_count'=>$enabled && $this->allows($user,'stock_opname') && $this->allows($user,'view_inventory'),
            'variant_opening'=>$enabled && VariantStock::enabled() && config('mobile_checkout.variant_opening_enabled') && $this->allows($user,'stock_opname') && $this->allows($user,'view_inventory') && $this->allows($user,'manage_inventory'),
            'variant_stock'=>$enabled && VariantStock::enabled() && $this->allows($user,'stock_opname') && $this->allows($user,'view_inventory') && $this->allows($user,'manage_inventory'),
            'warehouse_opening'=>$enabled && config('mobile_checkout.warehouse_opening_enabled') && \App\Services\WarehouseStock::enabled() && $this->allows($user,'manage_inventory') && $this->allows($user,'view_inventory') && $this->allows($user,'stock_opname'),
            'warehouse_stock'=>$enabled && \App\Services\WarehouseStock::enabled() && $this->allows($user,'manage_inventory') && $this->allows($user,'view_inventory'),
            'supplier_return_approve'=>$enabled && config('mobile_checkout.supplier_return_enabled') && $this->allows($user,'manage_inventory') && $this->allows($user,'view_inventory') && $this->allows($user,'approve_supplier_returns'),
            'warehouse_receipt_routing'=>$enabled && config('mobile_checkout.warehouse_receipt_routing_enabled') && config('mobile_checkout.partial_receipt_enabled') && \App\Services\WarehouseStock::enabled() && $this->allows($user,'manage_inventory') && $this->allows($user,'view_inventory'),
            'supplier_return'=>$enabled && config('mobile_checkout.supplier_return_enabled') && $this->allows($user,'manage_inventory') && $this->allows($user,'view_inventory'),
            'partial_receive'=>$enabled && config('mobile_checkout.partial_receipt_enabled') && $this->allows($user,'manage_inventory') && $this->allows($user,'view_inventory'),
            'receive_purchase'=>$enabled && $this->allows($user,'manage_inventory') && $this->allows($user,'view_inventory'),
        ]);
    }

    public function openShift(Request $request): JsonResponse
    {
        $data=$request->validate(['opening_cash'=>['required','integer','min:0','max:100000000000']]);
        return $this->write($request,['access_pos','manage_shifts'],'shift_open',$data,function(User $user) use ($data) {
            if (Shift::where('store_id',$user->store_id)->where('user_id',$user->id)->open()->lockForUpdate()->first()) {
                throw new OrderException('Shift aktif sudah ada. Periksa status shift.',409);
            }
            $shift=Shift::create(['store_id'=>$user->store_id,'user_id'=>$user->id,'opened_at'=>now(),
                'opening_cash'=>$data['opening_cash'],'status'=>'open']);
            $this->audit('shift','opened',$shift,$user,['opening_cash'=>$data['opening_cash']]);
            return ['shift_id'=>$shift->id,'status'=>'open'];
        });
    }

    public function closeShift(Request $request): JsonResponse
    {
        $data=$request->validate(['shift_id'=>['required','integer','min:1'],
            'closing_cash'=>['required','integer','min:0','max:100000000000'],'notes'=>['nullable','string','max:500']]);
        return $this->write($request,['access_pos','manage_shifts'],'shift_close',$data,function(User $user) use ($data) {
            $shift=Shift::where('store_id',$user->store_id)->where('user_id',$user->id)
                ->whereKey($data['shift_id'])->lockForUpdate()->first();
            if (!$shift || !$shift->isOpen()) {
                throw new OrderException('Shift tidak aktif. Periksa catatan sebelum mengulang.',409);
            }
            if ($shift->orders()->whereIn('payment_status',['unpaid','partial'])->where('status','!=','cancelled')->exists()) {
                throw new OrderException('Masih ada order belum dibayar pada shift ini.',409);
            }
            $shift->close((float)$data['closing_cash'],$data['notes']??null);
            $this->audit('shift','closed',$shift,$user,['closing_cash'=>$shift->closing_cash,'expected_cash'=>$shift->expected_cash]);
            return ['shift_id'=>$shift->id,'status'=>'closed','expected_cash'=>$shift->expected_cash,'cash_difference'=>$shift->cash_difference];
        });
    }

    public function refundCash(Request $request, int $id, OrderService $orders): JsonResponse
    {
        $data=$request->validate(['amount'=>['required','integer','min:1','max:100000000000'],
            'reason'=>['required','string','max:255'],'confirm_cash_returned'=>['required','accepted']]);
        return $this->write($request,['access_pos','refund_orders'],'cash_refund',$data+['order_id'=>$id],function(User $user) use ($data,$id,$orders) {
            // Only the original operator's still-open shift can record a cash return.
            $original=Order::where('store_id',$user->store_id)->whereKey($id)->firstOrFail();
            $shift=Shift::where('store_id',$user->store_id)->where('user_id',$user->id)
                ->whereKey($original->shift_id)->open()->lockForUpdate()->first();
            $order=Order::where('store_id',$user->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();
            if (!$shift || (int)$order->shift_id !== (int)$shift->id || (int)$order->user_id !== (int)$user->id ||
                $order->payment_status !== 'paid' || $order->status !== 'completed' ||
                (float)$order->total !== (float)$data['amount'] || $order->refunds()->exists()) {
                throw new OrderException('Refund tidak memenuhi syarat pilot. Rekonsiliasi melalui supervisor.',409);
            }
            $payments=Payment::where('order_id',$order->id)->lockForUpdate()->get();
            if ($payments->isEmpty() || $payments->contains(fn($p)=>$p->payment_method!=='cash') ||
                (float)$payments->sum('amount')!==(float)$order->total) {
                throw new OrderException('Refund non-tunai atau pembayaran tidak konsisten ditolak.',409);
            }
            $refunded=$orders->refund($order,$user,$data['reason']);
            $this->audit('order','cash_refund_recorded',$refunded,$user,['amount'=>$data['amount']]);
            return ['order_id'=>$refunded->id,'payment_status'=>$refunded->payment_status,'recorded_cash_return'=>$data['amount']];
        });
    }

    public function countStock(Request $request): JsonResponse
    {
        $data=$request->validate(['items'=>['required','array','list','min:1','max:100'],
            'items.*'=>['required','array:product_id,expected_stock,actual_stock'],
            'items.*.product_id'=>['required','integer','min:1','distinct'],
            'items.*.expected_stock'=>['required','integer','min:0','max:2147483647'],
            'items.*.actual_stock'=>['required','integer','min:0','max:2147483647'],
            'reason'=>['required','string','max:255']]);
        return $this->write($request,['view_inventory','stock_opname'],'stock_count',$data,function(User $user) use ($data) {
            $changes=[];
            foreach (collect($data['items'])->sortBy('product_id') as $line) {
                $product=Product::where('store_id',$user->store_id)->active()->where('track_stock',true)
                    ->whereKey($line['product_id'])->lockForUpdate()->first();
                if (!$product || (int)$product->stock_quantity!==(int)$line['expected_stock']) {
                    throw new OrderException('Stok telah berubah atau produk tidak valid. Muat ulang semua baris.',409);
                }
                $delta=(int)$line['actual_stock']-(int)$product->stock_quantity;
                if ($delta===0) continue;
                $ledger=$product->adjustStock($delta,'opname',$data['reason'],$user->id,'stock_opname');
                $changes[]=['product_id'=>$product->id,'ledger_id'=>$ledger->id,'stock'=>(int)$product->stock_quantity];
            }
            if ($changes) $this->audit('stock','mobile_opname',null,$user,['changes'=>$changes]);
            return ['changes'=>$changes];
        });
    }

    public function activateVariantStock(Request $request,int $id,VariantStock $stock): JsonResponse
    {
        $request->validate(['confirm_empty_product'=>['required','accepted']]);
        return $this->write($request,['view_inventory','manage_inventory','stock_opname'],'variant_activate',
            ['product_id'=>$id,'confirm_empty_product'=>true],function(User $u)use($id,$stock){
                $p=Product::where('store_id',$u->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();
                $stock->activate($p,$u);
                $this->audit('stock','variant_activated',$p,$u,[]);
                return ['product_id'=>$p->id,'stock_mode'=>'variant'];
            });
    }

    public function countVariantStock(Request $request,VariantStock $stock): JsonResponse
    {
        $data=$request->validate([
            'product_id'=>['required','integer','min:1'],'variant_id'=>['required','integer','min:1'],
            'expected_revision'=>['required','integer','min:0'],'actual_stock'=>['required','integer','min:0','max:2147483647'],
            'reason'=>['required','string','max:255'],
        ]);
        return $this->write($request,['view_inventory','manage_inventory','stock_opname'],'variant_count',$data,
            function(User $u)use($stock,$data){
                $p=Product::where('store_id',$u->store_id)->whereKey($data['product_id'])->lockForUpdate()->firstOrFail();
                if(!VariantStock::isVariant($p)||!VariantStock::enabled())throw new OrderException('Mode varian belum aktif.',409);
                $v=$p->variants()->whereKey($data['variant_id'])->where('is_active',true)->lockForUpdate()->firstOrFail();
                if((int)$v->stock_revision!==(int)$data['expected_revision'])throw new OrderException('Revisi stok berubah.',409);
                $delta=(int)$data['actual_stock']-(int)$v->stock_quantity;
                if($delta!==0){
                    $ledger=$stock->move($p,$v->id,$delta,'opname',$u,$data['reason'],'variant_opname',null,(int)$data['expected_revision']);
                    $this->audit('stock','variant_opname',$p,$u,['ledger_id'=>$ledger->id,'variant_id'=>$v->id]);
                }
                return ['product_id'=>$p->id,'variant_id'=>$v->id,'stock'=>(int)$data['actual_stock'],'aggregate'=>(int)$p->stock_quantity,
                    'revision'=>(int)$v->fresh()->stock_revision,'ledger_id'=>$ledger->id??null];
            });
    }

    public function previewVariantOpening(Request $request,int $id): JsonResponse
    {
        $u=$request->user();
        abort_unless($this->enabled()&&VariantStock::enabled()&&config('mobile_checkout.variant_opening_enabled'),403);
        foreach(['view_inventory','manage_inventory','stock_opname'] as $permission)abort_unless($this->allows($u,$permission),403);
        $p=Product::where('store_id',$u->store_id)->whereKey($id)->firstOrFail();
        if(VariantStock::isVariant($p)||!$p->is_active||!$p->track_stock||$p->stock_quantity<=0||
            \App\Models\OrderItem::where('product_id',$p->id)->exists()||
            \App\Models\PurchaseOrderItem::where('product_id',$p->id)->exists())
            return $this->json(['message'=>'Produk tidak memenuhi syarat alokasi awal.'],409);
        $variants=$p->variants()->orderBy('id')->limit(501)->get(['id','name','stock_quantity','stock_revision','is_active']);
        $active=$variants->where('is_active',true)->values();
        $rows=\App\Models\StockLedger::where('store_id',$u->store_id)->where('product_id',$id)->orderBy('id')->limit(10001)->get();
        if($variants->count()>500||$active->isEmpty()||$variants->contains(fn($v)=>$v->stock_quantity!=0||$v->stock_revision!=0)||
            $rows->count()>10000||$rows->isEmpty()||
            \App\Models\StockLedger::where('product_id',$id)->where('store_id','!=',$u->store_id)->exists())
            return $this->json(['message'=>'Ledger atau saldo varian memerlukan rekonsiliasi manual.'],409);
        try{$hash=\App\Services\VariantOpeningPlan::ledgerHash($rows->map(fn($m)=>$m->getAttributes())->all(),(int)$p->stock_quantity);}
        catch(\InvalidArgumentException $e){return $this->json(['message'=>'Ledger sumber tidak seimbang.'],409);}
        return $this->json(['product_id'=>$id,'name'=>$p->name,'expected_stock'=>(int)$p->stock_quantity,
            'expected_ledger_id'=>(int)$rows->last()->id,'expected_source_hash'=>$hash,'variants'=>$active->map(fn($v)=>['id'=>$v->id,'name'=>$v->name]),
            'preview_only'=>true]);
    }

    public function migrateVariantStock(Request $request,int $id,\App\Services\VariantOpeningService $service): JsonResponse
    {
        $data=$request->validate(['expected_stock'=>['required','integer','min:1','max:2147483647'],
            'expected_ledger_id'=>['required','integer','min:1'],'expected_source_hash'=>['required','regex:/\A[a-f0-9]{64}\z/'],'confirm_physical_count'=>['required','accepted'],
            'allocations'=>['required','array','list','min:1','max:500'],
            'allocations.*'=>['required','array:variant_id,quantity'],'allocations.*.variant_id'=>['required','integer','min:1','distinct'],
            'allocations.*.quantity'=>['required','integer','min:0','max:2147483647']]);
        return $this->write($request,['view_inventory','manage_inventory','stock_opname'],'variant_opening',$data+['product_id'=>$id],
            function(User $u)use($id,$data,$service){
                $p=Product::where('store_id',$u->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();
                return $service->migrate($p,$u,$data);
            });
    }

    public function warehousePlan(Request $request,int $id): JsonResponse
    {
        $u=$request->user();
        abort_unless($this->enabled()&&\App\Services\WarehouseStock::enabled()&&$this->allows($u,'manage_inventory')&&$this->allows($u,'view_inventory'),403);
        $p=Product::where('store_id',$u->store_id)->whereKey($id)->firstOrFail();
        $locations=\App\Models\Warehouse::where('store_id',$u->store_id)->where('is_active',true)->orderBy('name')->orderBy('id')->limit(201)->get(['id','name']);
        abort_if($locations->count()>200,409,'Lokasi melebihi batas pilot.');
        $variants=$p->variants()->orderBy('id')->limit(501)->get(['id','name','stock_quantity','is_active']);
        abort_if($variants->count()>500,409);
        $profile=DB::table('warehouse_stock_profiles')->where('store_id',$u->store_id)->where('product_id',$id)->first();
        $variant=(int)($request->validate(['variant_id'=>['nullable','integer','min:1']])['variant_id']??0);
        if(VariantStock::isVariant($p)&&$variant&&!$variants->contains(fn($v)=>(int)$v->id===$variant&&$v->is_active))abort(404);
        if(!VariantStock::isVariant($p)&&$variant)abort(422);
        $balances=DB::table('warehouse_stock_balances')->where('store_id',$u->store_id)->where('product_id',$id)->where('variant_key',$variant)->get()->keyBy('warehouse_id');
        $rows=$locations->map(fn($w)=>['id'=>$w->id,'name'=>$w->name,'quantity'=>(int)($balances[$w->id]->quantity??0),
            'revision'=>(int)($balances[$w->id]->revision??0)]);
        return $this->json(['product_id'=>$id,'name'=>$p->name,'tracking'=>(bool)$p->warehouse_tracking,
            'default_warehouse_id'=>$profile?->default_warehouse_id,'stock_mode'=>$p->stock_mode,
            'variants'=>$variants->where('is_active',true)->values(),'variant_id'=>$variant?:null,'locations'=>$rows,
            'preview_only'=>true]);
    }

    public function warehouseOpeningPreview(Request $request,int $id,\App\Services\WarehouseStock $stock): JsonResponse
    {
        $u=$request->user();
        abort_unless($this->enabled()&&$this->allows($u,'view_inventory')&&$this->allows($u,'manage_inventory')&&$this->allows($u,'stock_opname'),403);
        try{return $this->json(DB::transaction(function()use($u,$id,$stock){
            $p=Product::where('store_id',$u->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();
            $plan=$stock->openingPreview($p,$u);
            $locations=\App\Models\Warehouse::where('store_id',$u->store_id)->where('is_active',true)->orderBy('id')->limit(201)->get(['id','name']);
            if($locations->count()>200)throw new OrderException('Terlalu banyak lokasi.',409);
            return $plan+['locations'=>$locations,'name'=>$p->name,'tracking'=>false];
        }));}catch(OrderException $e){return $this->json(['message'=>$e->getMessage()],$e->status);}
    }
    public function warehouseOpening(Request $request,int $id,\App\Services\WarehouseStock $stock): JsonResponse
    {
        $d=$request->validate(['expected_stock'=>['required','integer','min:1','max:2147483647'],
            'history_digest'=>['required','regex:/\A[a-f0-9]{64}\z/'],'default_warehouse_id'=>['required','integer','min:1'],
            'allocations'=>['required','array','list','min:1','max:100'],'allocations.*'=>['required','array:warehouse_id,quantity,variant_id'],
            'allocations.*.variant_id'=>['sometimes','required','integer','min:1'],'allocations.*.warehouse_id'=>['required','integer','min:1'],'allocations.*.quantity'=>['required','integer','min:1','max:2147483647'],
            'reason'=>['required','string','max:255'],'confirm_count'=>['required','accepted']]);
        $rows=array_map(fn($r)=>['warehouse_id'=>(int)$r['warehouse_id'],'quantity'=>(int)$r['quantity']]+(isset($r['variant_id'])?['variant_id'=>(int)$r['variant_id']]:[]),$d['allocations']);
        usort($rows,fn($a,$b)=>[($a['variant_id']??0),$a['warehouse_id']]<=>[($b['variant_id']??0),$b['warehouse_id']]);
        $input=['product_id'=>$id,'expected_stock'=>(int)$d['expected_stock'],'history_digest'=>$d['history_digest'],
            'default_warehouse_id'=>(int)$d['default_warehouse_id'],'allocations'=>$rows,'reason'=>trim($d['reason']),'confirm_count'=>true];
        return $this->write($request,['view_inventory','manage_inventory','stock_opname'],'warehouse_opening',$input,function(User $u)use($id,$input,$stock){
            $p=Product::where('store_id',$u->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();
            return $stock->opening($p,$u,$input);
        });
    }

    public function warehouseActivate(Request $request,int $id,\App\Services\WarehouseStock $stock): JsonResponse
    {
        $data=$request->validate(['warehouse_id'=>['required','integer','min:1'],'confirm_empty_product'=>['required','accepted']]);
        return $this->write($request,['view_inventory','manage_inventory'],'warehouse_activate',
            ['product_id'=>$id,'warehouse_id'=>(int)$data['warehouse_id'],'confirm_empty_product'=>true],
            function(User $u)use($id,$data,$stock){
                $p=Product::where('store_id',$u->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();
                return $stock->activate($p,$u,(int)$data['warehouse_id']);
            });
    }

    public function warehouseTransfer(Request $request,int $id,\App\Services\WarehouseStock $stock): JsonResponse
    {
        $data=$request->validate(['variant_id'=>['nullable','integer','min:1'],'source_id'=>['required','integer','min:1'],
            'destination_id'=>['required','integer','min:1','different:source_id'],'quantity'=>['required','integer','min:1','max:2147483647'],
            'source_revision'=>['required','integer','min:0'],'destination_revision'=>['required','integer','min:0'],
            'reason'=>['required','string','max:255'],'confirm_transfer'=>['required','accepted']]);
        $input=['product_id'=>$id,'variant_id'=>isset($data['variant_id'])?(int)$data['variant_id']:null,
            'source_id'=>(int)$data['source_id'],'destination_id'=>(int)$data['destination_id'],'quantity'=>(int)$data['quantity'],
            'source_revision'=>(int)$data['source_revision'],'destination_revision'=>(int)$data['destination_revision'],
            'reason'=>trim($data['reason']),'confirm_transfer'=>true];
        return $this->write($request,['view_inventory','manage_inventory'],'warehouse_transfer',$input,function(User $u)use($id,$input,$stock){
            $p=Product::where('store_id',$u->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();
            return $stock->transfer($p,$u,$input);
        });
    }

    public function previewPartialReceipt(Request $request,int $id): JsonResponse
    {
        $u=$request->user();
        abort_unless($this->enabled()&&config('mobile_checkout.partial_receipt_enabled')&&
            $this->allows($u,'manage_inventory')&&$this->allows($u,'view_inventory'),403);
        $po=PurchaseOrder::where('store_id',$u->store_id)->whereKey($id)->firstOrFail();
        abort_unless(in_array($po->status,['pending','ordered','partial'],true),409);
        $items=$po->items()->orderBy('id')->limit(501)->get();
        abort_if($items->count()>500,409,'PO melebihi batas pilot.');
        $rows=$items->map(function($i)use($u){
            $p=Product::where('store_id',$u->store_id)->whereKey($i->product_id)->first();
            $v=$p&&$i->variant_id?$p->variants()->whereKey($i->variant_id)->first():null;
            return ['id'=>$i->id,'name'=>$p?->name??'Produk tidak valid','variant'=>$v?->name,
                'quantity'=>(int)$i->quantity,'received_quantity'=>(int)$i->received_quantity,
                'warehouse_tracking'=>(bool)$p?->warehouse_tracking,'eligible'=>$p&&$p->is_active&&$p->track_stock&&
                    (($p->stock_mode==='product'&&!$i->variant_id)||($p->stock_mode==='variant'&&VariantStock::enabled()&&$v&&$v->is_active))];
        });
        $locations=[];
        if(config('mobile_checkout.warehouse_receipt_routing_enabled')&&\App\Services\WarehouseStock::enabled()){
            $locations=\App\Models\Warehouse::where('store_id',$u->store_id)->where('is_active',true)->orderBy('id')->limit(201)->get(['id','name']);
            if($locations->count()>200)$locations=[];
        }
        return $this->json(['purchase_id'=>$id,'number'=>$po->po_number,'items'=>$rows,'locations'=>$locations,'preview_only'=>true]);
    }

    public function partialReceipt(Request $request,int $id,\App\Services\PurchasePartialReceipt $service): JsonResponse
    {
        $data=$request->validate(['confirm_received'=>['required','accepted'],'warehouse_id'=>['nullable','integer','min:1'],
            'items'=>['required','array','list','min:1','max:100'],
            'items.*'=>['required','array:item_id,quantity,expected_received'],
            'items.*.item_id'=>['required','integer','min:1','distinct'],
            'items.*.quantity'=>['required','integer','min:1','max:2147483647'],
            'items.*.expected_received'=>['required','integer','min:0','max:2147483647']]);
        $rows=array_map(fn($i)=>['item_id'=>(int)$i['item_id'],'quantity'=>(int)$i['quantity'],'expected_received'=>(int)$i['expected_received']],$data['items']);
        usort($rows,fn($a,$b)=>$a['item_id']<=>$b['item_id']);
        $warehouse=isset($data['warehouse_id'])?(int)$data['warehouse_id']:null;
        // Keep historic default-route request hash unchanged when no location is specified.
        $input=['purchase_id'=>$id,'items'=>$rows,'confirm_received'=>true];
        if($warehouse!==null)$input['warehouse_id']=$warehouse;
        return $this->write($request,['view_inventory','manage_inventory'],'purchase_partial_receive',
            $input,fn(User $u)=>$service->receive($u,$id,$rows,$warehouse));
    }

    public function supplierReturnIndex(Request $request): JsonResponse
    {
        $u=$request->user();
        abort_unless($this->enabled()&&config('mobile_checkout.supplier_return_enabled')&&$this->allows($u,'manage_inventory')&&$this->allows($u,'view_inventory'),403);
        $data=$request->validate(['kind'=>['required','in:receipts,returns'],'before'=>['nullable','integer','min:1']]);
        $receipt=$data['kind']==='receipts';
        $q=DB::table($receipt?'purchase_receipt_batches':'supplier_return_batches')->where('store_id',$u->store_id)
            ->when(isset($data['before']),fn($q)=>$q->where('id','<',$data['before']))->orderByDesc('id')->limit(51);
        $rows=$q->get($receipt?['id','purchase_order_id','created_at']:['id','purchase_order_id','receipt_batch_id','state','requested_by','reason','created_at']);
        $more=$rows->count()>50;$rows=$rows->take(50)->values();
        return $this->json(['data'=>$rows,'next_before'=>$more?(int)$rows->last()->id:null,'preview_only'=>true]);
    }

    public function supplierReturnDetail(Request $request,int $id): JsonResponse
    {
        $u=$request->user();
        abort_unless($this->enabled()&&config('mobile_checkout.supplier_return_enabled')&&$this->allows($u,'manage_inventory')&&$this->allows($u,'view_inventory'),403);
        $r=DB::table('supplier_return_batches')->where('store_id',$u->store_id)->where('id',$id)->first();
        abort_unless($r,404);
        return $this->json(['return_id'=>(int)$r->id,'state'=>$r->state,'requested_by'=>(int)$r->requested_by,
            'reason'=>$r->reason,'plan'=>json_decode($r->plan,true,512,JSON_THROW_ON_ERROR),
            'evidence'=>$r->evidence?json_decode($r->evidence,true,512,JSON_THROW_ON_ERROR):null,'preview_only'=>true]);
    }

    public function supplierReturnDecision(Request $request,int $id,\App\Services\SupplierReturns $returns): JsonResponse
    {
        $data=$request->validate(['decision'=>['required','in:cancel,reject'],'reason'=>['required','string','max:255']]);
        $permissions=['view_inventory','manage_inventory'];
        if($data['decision']==='reject')$permissions[]='approve_supplier_returns';
        $input=['return_id'=>$id,'decision'=>$data['decision'],'reason'=>trim($data['reason'])];
        return $this->write($request,$permissions,'supplier_return_decision',$input,
            fn(User $u)=>$returns->decide($u,$id,$input['decision'],$input['reason']));
    }

    public function supplierReturnPreview(Request $request,int $id,\App\Services\SupplierReturns $returns): JsonResponse
    {
        $u=$request->user();
        abort_unless($this->enabled()&&$this->allows($u,'manage_inventory')&&$this->allows($u,'view_inventory'),403);
        try{return $this->json(DB::transaction(fn()=>$returns->preview($u,$id)));}
        catch(OrderException $e){return $this->json(['message'=>$e->getMessage()],$e->status);}
    }

    public function supplierReturnDraft(Request $request,int $id,\App\Services\SupplierReturns $returns): JsonResponse
    {
        $data=$request->validate(['reason'=>['required','string','max:255'],
            'items'=>['required','array','list','min:1','max:100'],
            'items.*'=>['required','array:item_id,quantity,expected_returned'],
            'items.*.item_id'=>['required','integer','min:1','distinct'],
            'items.*.quantity'=>['required','integer','min:1','max:2147483647'],
            'items.*.expected_returned'=>['required','integer','min:0','max:2147483647']]);
        $rows=array_map(fn($i)=>['item_id'=>(int)$i['item_id'],'quantity'=>(int)$i['quantity'],'expected_returned'=>(int)$i['expected_returned']],$data['items']);
        usort($rows,fn($a,$b)=>$a['item_id']<=>$b['item_id']);
        $reason=trim($data['reason']);
        return $this->write($request,['view_inventory','manage_inventory'],'supplier_return_draft',
            ['receipt_batch_id'=>$id,'items'=>$rows,'reason'=>$reason],fn(User $u)=>$returns->draft($u,$id,$rows,$reason));
    }

    public function supplierReturnApprove(Request $request,int $id,\App\Services\SupplierReturns $returns): JsonResponse
    {
        $request->validate(['confirm_dispatched'=>['required','accepted']]);
        return $this->write($request,['view_inventory','manage_inventory','approve_supplier_returns'],'supplier_return_approve',
            ['return_id'=>$id,'confirm_dispatched'=>true],fn(User $u)=>$returns->approve($u,$id));
    }

    public function receivePurchase(Request $request,int $id): JsonResponse
    {
        $request->validate(['confirm_received'=>['required','accepted']]);
        return $this->write($request,['view_inventory','manage_inventory'],'purchase_receive',['purchase_id'=>$id,'confirm_received'=>true],function(User $user) use ($id) {
            $po=PurchaseOrder::where('store_id',$user->store_id)->whereKey($id)->firstOrFail();
            if (!$po->markReceived($user->id)) {
                throw new OrderException('PO sudah diterima. Periksa ledger stok.',409);
            }
            $this->audit('purchase','mobile_received',$po,$user,['total'=>$po->total]);
            return ['purchase_id'=>$po->id,'status'=>$po->status];
        });
    }

    public function createPurchase(Request $request,\App\Services\PurchaseDraftService $purchases): JsonResponse
    {
        $data=$request->validate(\App\Services\PurchaseDraftService::rules());
        return $this->write($request,['view_inventory','manage_inventory'],'purchase_create',$data,
            function(User $user)use($data,$purchases){
                $po=$purchases->create($user,$data);
                return ['purchase_id'=>$po->id,'number'=>$po->po_number,'status'=>$po->status,'total'=>$po->total];
            });
    }

    public function lookup(Request $request,string $key,MobileOperationLedger $ledger): JsonResponse
    {
        try {return $this->json($ledger->lookup($request->user(),$key));}
        catch(OrderException $e){return $this->json(['message'=>$e->getMessage()],$e->status);}
    }

    public function abandon(Request $request,string $key,MobileOperationLedger $ledger): JsonResponse
    {
        abort_unless(CheckoutResolution::matchesEpoch(config('mobile_checkout.epoch'),$request->input('epoch')),409);
        $request->validate(['confirm_no_action'=>['required','accepted']]);
        try {return $this->json($ledger->abandon($request->user(),$key));}
        catch(OrderException $e){return $this->json(['message'=>$e->getMessage()],$e->status);}
    }

    private function write(Request $request,array $permissions,string $operation,array $input,callable $fn): JsonResponse
    {
        abort_unless($this->enabled(),403);
        abort_unless(CheckoutResolution::matchesEpoch(config('mobile_checkout.epoch'),$request->input('epoch')),409);
        $key=$request->validate(['request_key'=>['required','uuid']])['request_key'];
        $epoch=$request->input('epoch');
        $user=$request->user();
        foreach ($permissions as $permission) abort_unless($this->allows($user,$permission),403);
        try {
            return $this->json(DB::transaction(function() use ($user,$permissions,$fn,$key,$epoch,$operation,$input) {
                $current=PosWriteGuard::operator($user);
                $store=Store::whereKey($current->store_id)->lockForUpdate()->firstOrFail();
                if (!$store->is_active || $store->currency!=='IDR') throw new OrderException('Toko tidak memenuhi syarat pilot.',403);
                foreach ($permissions as $permission) {
                    if (!$this->allows($current,$permission)) throw new OrderException('Izin berubah.',403);
                }
                $current->setRelation('store',$store);
                $receipt=app(MobileOperationLedger::class)->execute($current,$key,$operation,$epoch,$input,fn()=>$fn($current));
                // Preserve the existing success fields for older callers; receipt is authoritative.
                return ($receipt['result']??[])+['receipt'=>$receipt];
            },3));
        } catch (OrderException $e) {
            return $this->json(['message'=>$e->getMessage()],$e->status);
        }
    }

    private function enabled(): bool
    {
        return (bool)config('mobile_checkout.enabled') && (bool)config('mobile_checkout.operations_enabled')
            && CheckoutResolution::validEpoch(config('mobile_checkout.epoch'));
    }

    private function allows(User $user,string $permission): bool
    {
        return $user->checkPermissionTo($permission,'web');
    }

    private function audit(string $type,string $action,$subject,User $user,array $properties): void
    {
        // The pilot refuses changes if its audit entry could not be persisted.
        if (!ActivityLogger::log($type,$action,'Operasi mobile '.$action,$subject,$properties,$user)) {
            throw new OrderException('Audit gagal; operasi dibatalkan.',503);
        }
    }

    private function json(array $data,int $status=200): JsonResponse
    {
        return response()->json($data,$status)->header('Cache-Control','no-store, private');
    }
}
