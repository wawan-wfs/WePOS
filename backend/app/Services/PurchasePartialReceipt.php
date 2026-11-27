<?php

namespace App\Services;

use App\Models\{Product,PurchaseOrder,Supplier,User};
use Illuminate\Support\Facades\DB;

final class PurchasePartialReceipt
{
    public function receive(User $actor,int $id,array $requested,?int $warehouseId=null): array
    {
        if(DB::transactionLevel()<1)throw new \LogicException('Locked operation transaction required');
        if(!config('mobile_checkout.partial_receipt_enabled'))throw new OrderException('Pilot penerimaan parsial nonaktif.',409);
        if($warehouseId!==null&&!config('mobile_checkout.warehouse_receipt_routing_enabled'))throw new OrderException('Pilot rute penerimaan nonaktif.',409);
        $po=PurchaseOrder::where('store_id',$actor->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();
        if(!in_array($po->status,['pending','ordered','partial'],true))throw new OrderException('Status PO terminal.',409);
        $items=$po->items()->orderBy('product_id')->orderBy('variant_id')->orderBy('id')->limit(501)->lockForUpdate()->get();
        try{$plan=PurchaseReceiptPlan::plan($items->map(fn($i)=>$i->only(['id','quantity','received_quantity']))->all(),$requested);}
        catch(\InvalidArgumentException){throw new OrderException('Sisa atau revisi penerimaan berubah. Muat ulang PO.',409);}
        $supplier=Supplier::where('store_id',$actor->store_id)->whereKey($po->supplier_id)->lockForUpdate()->firstOrFail();
        $byId=$items->keyBy('id');$byLine=collect($plan['lines'])->keyBy('item_id');
        // All stock writes follow deterministic product/variant order; the PO lock fences legacy receive.
        $batch=DB::table('purchase_receipt_batches')->insertGetId([
            'store_id'=>$actor->store_id,'purchase_order_id'=>$id,'user_id'=>$actor->id,'evidence'=>'[]','created_at'=>now(),
        ]);
        $evidence=[];
        foreach($items as $i){
            $line=$byLine->get($i->id);if(!$line)continue;
            $product=Product::where('store_id',$actor->store_id)->whereKey($i->product_id)->lockForUpdate()->firstOrFail();
            if(!$product->is_active||!$product->track_stock)throw new OrderException('Penerimaan parsial memerlukan produk stok aktif.',409);
            $quantity=$line['quantity'];$cost=(string)$i->unit_price;
            try{PurchaseAmounts::minor($cost);}catch(\InvalidArgumentException){throw new OrderException('Harga PO tidak valid.',409);}
            if(VariantStock::isVariant($product)){
                if(!$i->variant_id)throw new OrderException('Varian wajib.',409);
                $variant=$product->variants()->whereKey($i->variant_id)->where('is_active',true)->lockForUpdate()->firstOrFail();
                $ledger=app(VariantStock::class)->move($product,(int)$variant->id,$quantity,'in',$actor,
                    'Penerimaan parsial '.$po->po_number,'purchase_receipt_batch',$batch,null,$cost,$warehouseId);
                $variant->forceFill(['cost_price'=>$cost])->save();
            }else{
                if($i->variant_id||$product->stock_mode!=='product'||(int)$product->stock_quantity<0||
                    (int)$product->stock_quantity>StockArithmetic::MAX-$quantity)throw new OrderException('Stok produk tidak valid.',409);
                $ledger=$product->adjustStock($quantity,'in','Penerimaan parsial '.$po->po_number,$actor->id,'purchase_receipt_batch',$batch,$warehouseId);
                $ledger->update(['unit_cost'=>$cost]);
                $product->update(['cost_price'=>$cost]);
            }
            $movement=$product->warehouse_tracking?DB::table('warehouse_stock_movements')->where('store_id',$actor->store_id)->where('stock_ledger_id',$ledger->id)->first():null;
            if($product->warehouse_tracking&&(!$movement||($warehouseId!==null&&(int)$movement->destination_id!==$warehouseId)))throw new OrderException('Bukti lokasi penerimaan hilang.',409);
            $i->update(['received_quantity'=>$line['after']]);
            $evidence[]=$line+['product_id'=>(int)$product->id,'variant_id'=>$i->variant_id,'ledger_id'=>$ledger->id,'unit_cost'=>$cost,'warehouse_id'=>$movement?(int)$movement->destination_id:null];
        }
        $po->update(['status'=>$plan['status'],'received_date'=>$plan['status']==='received'?now():null]);
        $supplier->updateStats();
        $result=['purchase_id'=>$id,'batch_id'=>$batch,'status'=>$plan['status'],'received_units'=>$plan['received_units'],
            'remaining_units'=>$plan['remaining_units'],'lines'=>$evidence];
        DB::table('purchase_receipt_batches')->where('id',$batch)->update(['evidence'=>json_encode($result,JSON_THROW_ON_ERROR)]);
        app(InventoryGl::class)->syncBatch($actor,'purchase_receipt_batch',$batch);
        if(!ActivityLogger::log('purchase','partial_received','Penerimaan PO berdasarkan baris',$po,['batch_id'=>$batch],$actor))
            throw new OrderException('Audit gagal.',503);
        return $result;
    }
}
