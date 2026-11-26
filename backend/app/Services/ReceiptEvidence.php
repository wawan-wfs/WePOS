<?php
namespace App\Services;

use App\Models\{PurchaseOrder,StockLedger};
use Illuminate\Support\Facades\DB;

/** Shared three-way evidence: persisted receipt, PO line and stock ledger. */
final class ReceiptEvidence
{
    public function batch(int $store,int $id): array
    {
        $batch=DB::table('purchase_receipt_batches')->where('store_id',$store)->where('id',$id)->first();
        if(!$batch)throw new OrderException('Bukti penerimaan tidak ditemukan.',409);
        $po=PurchaseOrder::where('store_id',$store)->whereKey($batch->purchase_order_id)->firstOrFail();
        $data=json_decode($batch->evidence,true,512,JSON_THROW_ON_ERROR);
        if((int)($data['batch_id']??0)!==$id||(int)($data['purchase_id']??0)!==(int)$po->id||empty($data['lines'])||count($data['lines'])>100)
            throw new OrderException('Bukti batch tidak konsisten.',409);
        $out=[];$seen=[];$total=0;
        foreach($data['lines'] as $l){
            $item=$po->items()->whereKey($l['item_id'])->first();
            $m=StockLedger::where('store_id',$store)->whereKey($l['ledger_id'])->first();
            $qty=(int)$l['quantity'];
            if(!$item||!$m||isset($out[$m->id])||isset($seen[$item->id])||$qty<1||
                (int)$item->product_id!==(int)$l['product_id']||(int)$item->variant_id!==(int)$l['variant_id']||
                (int)$item->received_quantity<(int)$l['after']||(int)$l['after']-(int)$l['before']!==$qty||
                $m->type!=='in'||$m->reference_type!=='purchase_receipt_batch'||(int)$m->reference_id!==$id||
                (int)$m->product_id!==(int)$item->product_id||(int)$m->variant_id!==(int)$item->variant_id||(int)$m->quantity!==$qty)
                throw new OrderException('Bukti baris penerimaan tidak cocok.',409);
            try{
                $unit=AccountingPolicy::minor($m->unit_cost);
                if($unit!==AccountingPolicy::minor($l['unit_cost'])||$unit!==AccountingPolicy::minor($item->unit_price))
                    throw new \InvalidArgumentException('Cost changed');
                $value=AccountingPolicy::extendedCost($unit,$qty);
                if($value>AccountingPolicy::MAX-$total)throw new \InvalidArgumentException('Overflow');
            }catch(\InvalidArgumentException){throw new OrderException('Bukti harga penerimaan tidak valid.',409);}
            $total+=$value;$seen[$item->id]=true;
            $out[(int)$m->id]=['ledger_id'=>(int)$m->id,'item_id'=>(int)$item->id,'product_id'=>(int)$m->product_id,
                'variant_key'=>(int)$m->variant_id,'quantity'=>$qty,'unit_minor'=>$unit,'value_minor'=>$value];
        }
        ksort($out,SORT_NUMERIC);
        return ['batch_id'=>$id,'purchase_id'=>(int)$po->id,'supplier_id'=>(int)$po->supplier_id,'lines'=>$out,'total_minor'=>$total];
    }
}
