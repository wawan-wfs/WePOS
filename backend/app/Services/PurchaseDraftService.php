<?php

namespace App\Services;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class PurchaseDraftService
{
    public static function rules(): array
    {
        return [
            'supplier_id'=>['required','integer','min:1'],
            'expected_date'=>['required','date_format:Y-m-d'],
            'items'=>['required','array','list','min:1','max:100'],
            'items.*'=>['required','array:product_id,variant_id,quantity,unit_price'],
            'items.*.product_id'=>['required','integer','min:1'],
            'items.*.variant_id'=>['nullable','integer','min:1'],
            'items.*.quantity'=>['required','integer','min:1','max:1000000'],
            'items.*.unit_price'=>['required','numeric','min:0','max:999999999','decimal:0,2'],
            'notes'=>['nullable','string','max:2000'],
        ];
    }

    public function create(User $user,array $input): PurchaseOrder
    {
        return DB::transaction(function()use($user,$input){
            $user=PosWriteGuard::operator($user);
            if (!$user->checkPermissionTo('manage_inventory','web')) throw new OrderException('Izin pembelian tidak tersedia.',403);
            $store=Store::whereKey($user->store_id)->lockForUpdate()->firstOrFail();
            if (!$store->is_active) throw new OrderException('Toko tidak aktif.',403);
            $supplier=Supplier::where('store_id',$store->id)->active()->whereKey($input['supplier_id'])->lockForUpdate()->first();
            if (!$supplier) throw new OrderException('Supplier tidak aktif atau tidak ditemukan.');
            try{$priced=PurchaseAmounts::lines($input['items']);}
            catch(\InvalidArgumentException $e){throw new OrderException('Baris, harga, atau total PO tidak valid.');}
            $items=collect($priced['items']);
            $ids=$items->pluck('product_id')->unique();
            $products=Product::where('store_id',$store->id)->active()->whereIn('id',$ids)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if($products->count()!==$ids->count())throw new OrderException('Produk pembelian tidak valid.');
            foreach($items as $item){
                $product=$products->get($item['product_id']);
                if(VariantStock::isVariant($product)){
                    if(!VariantStock::enabled()||!$product->track_stock||!$item['variant_id']||
                        !$product->variants()->whereKey($item['variant_id'])->where('is_active',true)->lockForUpdate()->first())
                        throw new OrderException('Varian pembelian tidak tersedia.',409);
                }elseif($item['variant_id']!==null){
                    throw new OrderException('Produk mode stok biasa tidak menerima alokasi varian.');
                }
            }
            $po=PurchaseOrder::create(['store_id'=>$store->id,'supplier_id'=>$supplier->id,
                'user_id'=>$user->id,'po_number'=>PurchaseOrder::generatePoNumber($store->id),
                'order_date'=>now(),'expected_date'=>$input['expected_date'],'notes'=>$input['notes']??null,'status'=>'pending','total'=>$priced['total']]);
            foreach($items as $item)$po->items()->create($item);
            if (!ActivityLogger::log('purchase','created','Membuat PO '.$po->po_number,$po,['total'=>(float)$po->total],$user)) {
                throw new OrderException('Audit gagal; PO dibatalkan.',503);
            }
            return $po;
        },3);
    }
}
