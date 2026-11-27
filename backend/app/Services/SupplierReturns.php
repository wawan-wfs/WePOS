<?php

namespace App\Services;

use App\Models\{Product,PurchaseOrder,StockLedger,User};
use Illuminate\Support\Facades\DB;

/** Return of physical goods only. No supplier credit, liability, cash or COGS posting. */
final class SupplierReturns
{
    private const TABLE='supplier_return_batches';

    private function enabled(): void
    {
        if(!config('mobile_checkout.supplier_return_enabled'))throw new OrderException('Pilot retur supplier nonaktif.',409);
        if(DB::transactionLevel()<1)throw new \LogicException('Supplier returns require transaction');
    }

    private function source(User $u,int $batchId): array
    {
        $batch=DB::table('purchase_receipt_batches')->where('store_id',$u->store_id)->where('id',$batchId)->first();
        if(!$batch)throw new OrderException('Bukti penerimaan tidak ditemukan.',404);
        // Lock PO before receipt and return history, shared with receipt writers.
        $po=PurchaseOrder::where('store_id',$u->store_id)->whereKey($batch->purchase_order_id)->lockForUpdate()->firstOrFail();
        $batch=DB::table('purchase_receipt_batches')->where('store_id',$u->store_id)->where('purchase_order_id',$po->id)->where('id',$batchId)->lockForUpdate()->first();
        if(!$batch)throw new OrderException('Bukti penerimaan berubah.',409);
        $data=json_decode($batch->evidence,true,512,JSON_THROW_ON_ERROR);
        if((int)($data['batch_id']??0)!==$batchId||(int)($data['purchase_id']??0)!==(int)$po->id||empty($data['lines'])||count($data['lines'])>100)
            throw new OrderException('Bukti penerimaan tidak konsisten.',409);
        foreach($data['lines'] as $line){
            $item=$po->items()->whereKey($line['item_id'])->first();
            $ledger=StockLedger::where('store_id',$u->store_id)->whereKey($line['ledger_id'])->first();
            if(!$item||!$ledger||(int)$item->product_id!==(int)$line['product_id']||
                (int)$item->variant_id!==(int)$line['variant_id']||(int)$item->received_quantity<(int)$line['quantity']||
                $ledger->type!=='in'||$ledger->reference_type!=='purchase_receipt_batch'||(int)$ledger->reference_id!==$batchId||
                (int)$ledger->product_id!==(int)$line['product_id']||(int)$ledger->variant_id!==(int)$line['variant_id']||
                (int)$ledger->quantity!==(int)$line['quantity']||
                PurchaseAmounts::minor($ledger->unit_cost)!==PurchaseAmounts::minor($line['unit_cost']))
                throw new OrderException('Ledger penerimaan tidak cocok.',409);
            if(isset($line['warehouse_id'])){
                $movement=DB::table('warehouse_stock_movements')->where('store_id',$u->store_id)->where('stock_ledger_id',$ledger->id)->first();
                if(!$movement||(int)$movement->destination_id!==(int)$line['warehouse_id']||(int)$movement->quantity!==(int)$line['quantity'])
                    throw new OrderException('Bukti gudang penerimaan tidak cocok.',409);
            }
        }
        $rows=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('receipt_batch_id',$batchId)
            ->where('state','approved')->orderBy('id')->limit(1001)->lockForUpdate()->get();
        if($rows->count()>1000)throw new OrderException('Riwayat retur melebihi batas pilot.',409);
        $returned=[];
        foreach($rows as $row){
            $e=json_decode($row->evidence,true,512,JSON_THROW_ON_ERROR);
            if((int)$row->purchase_order_id!==(int)$po->id||(int)$row->supplier_id!==(int)$po->supplier_id||
                empty($e['lines'])||($e['settlement_recorded']??null)!==false)
                throw new OrderException('Bukti retur tidak konsisten.',409);
            foreach($e['lines'] as $line){
                $id=$line['item_id'];$returned[$id]=($returned[$id]??0)+(int)$line['quantity'];
            }
        }
        return [$po,$data['lines'],$returned];
    }

    private function plan(array $source,array $returned,array $requested): array
    {
        try{return SupplierReturnPlan::plan($source,$returned,$requested);}
        catch(\InvalidArgumentException){throw new OrderException('Jumlah, nilai, atau revisi retur tidak valid. Muat ulang bukti.',409);}
    }

    public function preview(User $u,int $batch): array
    {
        $this->enabled();
        [$po,$source,$returned]=$this->source($u,$batch);
        return ['purchase_id'=>$po->id,'receipt_batch_id'=>$batch,'supplier_id'=>$po->supplier_id,
            'lines'=>array_map(fn($l)=>$l+['returned'=>(int)($returned[$l['item_id']]??0)],$source),
            'preview_only'=>true,'settlement_recorded'=>false];
    }

    public function draft(User $u,int $batch,array $requested,string $reason): array
    {
        $this->enabled();
        [$po,$source,$returned]=$this->source($u,$batch);
        $plan=$this->plan($source,$returned,$requested);
        if(trim($reason)==='')throw new OrderException('Alasan retur wajib.',422);
        $id=DB::table(self::TABLE)->insertGetId(['store_id'=>$u->store_id,'purchase_order_id'=>$po->id,
            'receipt_batch_id'=>$batch,'supplier_id'=>$po->supplier_id,'requested_by'=>$u->id,'state'=>'pending',
            'reason'=>$reason,'plan'=>json_encode($plan,JSON_THROW_ON_ERROR),'created_at'=>now()]);
        if(!ActivityLogger::log('purchase','supplier_return_requested','Permintaan retur fisik',$po,['return_id'=>$id],$u))
            throw new OrderException('Audit gagal.',503);
        return ['return_id'=>$id,'state'=>'pending','requested_by'=>$u->id,'reason'=>$reason]+$plan;
    }

    public function decide(User $u,int $id,string $decision,string $reason): array
    {
        $this->enabled();
        $row=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('id',$id)->lockForUpdate()->first();
        if(!$row)throw new OrderException('Retur tidak ditemukan.',404);
        if(!in_array($decision,['cancel','reject'],true)||trim($reason)==='')throw new OrderException('Keputusan tidak valid.',422);
        try{$state=ProcurementPolicy::terminal($row->state,(int)$row->requested_by,(int)$u->id,$decision,$u->checkPermissionTo('approve_supplier_returns','web'));}
        catch(\InvalidArgumentException){throw new OrderException('Keputusan retur tidak diizinkan atau sudah terminal.',409);}
        $result=['return_id'=>$id,'state'=>$state,'decided_by'=>(int)$u->id,'decision_reason'=>$reason,
            'decided_at'=>now()->toIso8601String(),'settlement_recorded'=>false,'stock_changed'=>false];
        if(DB::table(self::TABLE)->where('store_id',$u->store_id)->where('id',$id)->where('state','pending')
            ->update(['state'=>$state,'evidence'=>json_encode($result,JSON_THROW_ON_ERROR)])!==1)
            throw new OrderException('Status retur berubah.',409);
        if(!ActivityLogger::log('purchase','supplier_return_'.$state,'Keputusan retur fisik',null,['return_id'=>$id,'reason'=>$reason],$u))
            throw new OrderException('Audit gagal.',503);
        return $result;
    }

    public function approve(User $u,int $id): array
    {
        $this->enabled();
        $ref=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('id',$id)->first();
        if(!$ref)throw new OrderException('Retur tidak ditemukan.',404);
        [$po,$source,$returned]=$this->source($u,(int)$ref->receipt_batch_id);
        $row=DB::table(self::TABLE)->where('store_id',$u->store_id)->where('id',$id)->lockForUpdate()->first();
        if(!$row||$row->state!=='pending'||(int)$row->requested_by===(int)$u->id||
            (int)$row->purchase_order_id!==(int)$po->id||(int)$row->supplier_id!==(int)$po->supplier_id)
            throw new OrderException('Retur harus disetujui operator berbeda dan belum diproses.',409);
        try{ProcurementPolicy::terminal($row->state,(int)$row->requested_by,(int)$u->id,'approve',$u->checkPermissionTo('approve_supplier_returns','web'));}
        catch(\InvalidArgumentException){throw new OrderException('Persetujuan retur tidak diizinkan.',403);}
        $stored=json_decode($row->plan,true,512,JSON_THROW_ON_ERROR);
        $requested=array_map(fn($l)=>array_intersect_key($l,array_flip(['item_id','quantity','expected_returned'])),$stored['lines']);
        $plan=$this->plan($source,$returned,$requested);
        if($plan!==$stored)throw new OrderException('Bukti retur berubah. Ajukan ulang.',409);
        $lines=$plan['lines'];
        usort($lines,fn($a,$b)=>[$a['product_id'],$a['variant_id']??0,$a['item_id']]<=>[$b['product_id'],$b['variant_id']??0,$b['item_id']]);
        $evidence=[];
        foreach($lines as $line){
            $p=Product::where('store_id',$u->store_id)->whereKey($line['product_id'])->lockForUpdate()->firstOrFail();
            if(!$p->is_active||!$p->track_stock)throw new OrderException('Produk retur tidak aktif atau tidak dilacak.',409);
            $qty=$line['quantity'];$variant=$line['variant_id'];$location=null;
            if($p->warehouse_tracking){
                $profile=DB::table('warehouse_stock_profiles')->where('store_id',$u->store_id)->where('product_id',$p->id)->lockForUpdate()->first();
                $original=DB::table('warehouse_stock_movements')->where('store_id',$u->store_id)->where('product_id',$p->id)
                    ->where('stock_ledger_id',$line['receipt_ledger_id'])->where('variant_key',$variant??0)->where('kind','aggregate')->first();
                if(!$profile)throw new OrderException('Profil gudang tidak tersedia.',409);
                if(!$original){
                    $location=app(WarehouseHistoricalTransactions::class)->receiptLocation($p,(int)$line['receipt_ledger_id'],(int)($variant??0),(int)$line['received']);
                }else{
                    if($original->source_id!==null||(int)$original->quantity!==$line['received']||(int)$original->destination_id<1)
                        throw new OrderException('Lokasi penerimaan asli tidak cocok.',409);
                    $location=(int)$original->destination_id;
                }
                if(isset($line['warehouse_id'])&&(int)$line['warehouse_id']!==$location)throw new OrderException('Lokasi receipt berubah.',409);
            }
            if(VariantStock::isVariant($p)){
                if(!$variant)throw new OrderException('Varian retur tidak valid.',409);
                $ledger=app(VariantStock::class)->move($p,$variant,-$qty,'out',$u,$row->reason,
                    'supplier_return_batch',$id,null,$line['unit_cost'],$location,$location);
            }else{
                if($variant||$p->stock_mode!=='product'||(int)$p->stock_quantity<$qty||(int)$p->stock_quantity>StockArithmetic::MAX)
                    throw new OrderException('Stok retur tidak mencukupi atau mode berubah.',409);
                $ledger=$p->adjustStock(-$qty,'out',$row->reason,$u->id,'supplier_return_batch',$id,$location,$location);
                $ledger->update(['unit_cost'=>$line['unit_cost']]);
            }
            $evidence[]=$line+['return_ledger_id'=>(int)$ledger->id,'warehouse_id'=>$location];
        }
        $result=['return_id'=>$id,'state'=>'approved','approved_by'=>$u->id,'lines'=>$evidence,
            'reference_value'=>$plan['reference_value'],'settlement_recorded'=>false];
        if(DB::table(self::TABLE)->where('id',$id)->where('store_id',$u->store_id)->where('state','pending')
            ->update(['state'=>'approved','approved_by'=>$u->id,'approved_at'=>now(),'evidence'=>json_encode($result,JSON_THROW_ON_ERROR)])!==1)
            throw new OrderException('Status retur berubah.',409);
        app(InventoryGl::class)->syncBatch($u,'supplier_return_batch',$id);
        if(!ActivityLogger::log('purchase','supplier_return_dispatched','Retur fisik disetujui',$po,['return_id'=>$id],$u))
            throw new OrderException('Audit gagal.',503);
        return $result;
    }
}
