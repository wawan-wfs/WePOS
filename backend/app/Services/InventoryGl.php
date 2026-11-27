<?php
namespace App\Services;

use App\Models\{Order,Product,StockLedger,User};
use Illuminate\Support\Facades\DB;

/** Opt-in stock-key opening and append-only actual-cost postings, never retrospective revenue. */
final class InventoryGl
{
    private const PROFILE='inventory_gl_profiles';
    private const ENTRY='inventory_gl_entries';

    public static function enrolled(Product $p,?int $variant=null): bool
    {
        return DB::table(self::PROFILE)->where('store_id',$p->store_id)->where('product_id',$p->id)
            ->when($variant!==null,fn($q)=>$q->where('variant_key',$variant))->exists();
    }

    public static function guardMove(Product $p,int $variant,string $type,?string $ref): void
    {
        if(!self::enrolled($p,$variant))return;
        if(DB::transactionLevel()<1||!in_array([$type,$ref],[['in','purchase_receipt_batch'],['sale','order'],['refund','order'],['out','supplier_return_batch']],true))
            throw new OrderException('Stok GL aktif: mutasi harus melalui penerimaan parsial, penjualan, refund atau retur terverifikasi.',409);
    }

    public function openingPlan(User $u,array $data): array
    {
        if(DB::transactionLevel()<1||!config('mobile_checkout.inventory_gl_enabled')||
            !in_array($data['valuation_method']??null,['fifo','weighted_average'],true)||
            !preg_match('/\A[a-f0-9]{64}\z/',$data['source_digest']??''))throw new OrderException('Kebijakan pembukaan tidak valid.',409);
        $p=Product::where('store_id',$u->store_id)->whereKey($data['subject_id'])->lockForUpdate()->firstOrFail();
        $variant=(int)$data['variant_key'];$method=$data['valuation_method'];
        if(!$p->is_active||self::enrolled($p,$variant))throw new OrderException('Profil persediaan sudah aktif atau produk tidak aktif.',409);
        $r=app(ActualInventoryCost::class)->replay($p,$variant,$method);
        if(!hash_equals($r['digest'],$data['source_digest'])||$r['value_minor']!==(int)$data['amount_minor'])
            throw new OrderException('Saldo pembukaan atau digest berubah. Hitung ulang.',409);
        if(DB::table('actual_cost_snapshots')->where('store_id',$u->store_id)->where('product_id',$p->id)->where('variant_key',$variant)
            ->where('method','!=',$method)->exists()||
            (config('mobile_checkout.actual_cost_enabled')&&config('mobile_checkout.actual_cost_method')!==$method))
            throw new OrderException('Metode actual cost harus konsisten.',409);
        return $r;
    }

    public function open(User $u,object $auth): void
    {
        if($auth->kind!=='inventory_opening'||$auth->state!=='approved'||(int)$auth->store_id!==(int)$u->store_id)
            throw new OrderException('Otorisasi pembukaan tidak valid.',409);
        $r=$this->openingPlan($u,(array)$auth);$anchor=(int)(array_key_last($r['events'])??0);
        $id=DB::table(self::PROFILE)->insertGetId(['store_id'=>$u->store_id,'product_id'=>$auth->subject_id,'variant_key'=>$auth->variant_key,
            'authorization_id'=>$auth->id,'anchor_ledger_id'=>$anchor,'opening_stock'=>$r['stock'],'opening_minor'=>$r['value_minor'],
            'method'=>$r['method'],'opening_digest'=>$r['digest'],'created_at'=>now()]);
        $profile=DB::table(self::PROFILE)->where('id',$id)->first();
        $this->append($profile,$u,$anchor,'opening',$r['value_minor'],$r['stock'],$r['value_minor'],$r['digest']);
    }

    public function syncOrder(Order $o,User $u,string $type): void
    {
        $moves=StockLedger::where('store_id',$o->store_id)->where('reference_type','order')->where('reference_id',$o->id)
            ->where('type',$type)->orderBy('product_id')->orderBy('variant_id')->get();
        $this->syncMoves($u,$moves);
    }

    public function syncBatch(User $u,string $type,int $id): void
    {
        $moves=StockLedger::where('store_id',$u->store_id)->where('reference_type',$type)->where('reference_id',$id)
            ->orderBy('product_id')->orderBy('variant_id')->get();
        $this->syncMoves($u,$moves);
    }

    private function syncMoves(User $u,$moves): void
    {
        $seen=[];
        foreach($moves as $m){
            $key=$m->product_id.':'.(int)$m->variant_id;if(isset($seen[$key]))continue;$seen[$key]=true;
            $profile=DB::table(self::PROFILE)->where('store_id',$u->store_id)->where('product_id',$m->product_id)->where('variant_key',(int)$m->variant_id)->first();
            if(!$profile)continue;
            $p=Product::withTrashed()->where('store_id',$u->store_id)->whereKey($m->product_id)->lockForUpdate()->firstOrFail();
            $this->sync($u,$p,(int)$m->variant_id);
        }
    }

    public function sync(User $u,Product $p,int $variant,bool $allowAppend=true): array
    {
        if(DB::transactionLevel()<1||(int)$u->store_id!==(int)$p->store_id)throw new OrderException('Scope GL tidak valid.',409);
        $profile=DB::table(self::PROFILE)->where('store_id',$u->store_id)->where('product_id',$p->id)->where('variant_key',$variant)->lockForUpdate()->first();
        if(!$profile)throw new OrderException('Pembukaan GL belum disetujui.',409);
        if(config('mobile_checkout.actual_cost_enabled')&&config('mobile_checkout.actual_cost_method')!==$profile->method)
            throw new OrderException('Metode actual cost berbeda dari profil GL.',409);
        $r=app(ActualInventoryCost::class)->replay($p,$variant,$profile->method);
        $anchor=(int)$profile->anchor_ledger_id;
        $prefix=array_values(array_filter($r['source_rows'],fn($row)=>$row['id']<=$anchor));
        $hash=hash('sha256',json_encode([$profile->method,$prefix],JSON_THROW_ON_ERROR));
        $opening=$anchor===0?['stock_after'=>0,'value_after'=>0]:($r['events'][$anchor]??null);
        if(!$opening||!hash_equals($profile->opening_digest,$hash)||$opening['stock_after']!==(int)$profile->opening_stock||$opening['value_after']!==(int)$profile->opening_minor)
            throw new OrderException('Bukti saldo pembukaan berubah.',409);
        $rows=DB::table(self::ENTRY)->where('profile_id',$profile->id)->orderBy('stock_ledger_id')->limit(10002)->get()->keyBy('stock_ledger_id');
        $start=$rows->get($anchor);
        if(!$start)$this->fail();
        $this->assertEntry($start,$profile,'opening',(int)$profile->opening_minor,(int)$profile->opening_stock,(int)$profile->opening_minor,$hash);
        $rows->forget($anchor);$added=0;$gap=false;
        foreach($r['source_rows'] as $source){
            $id=$source['id'];if($id<=$anchor)continue;
            $event=$r['events'][$id];
            // Historical sales before opening have no current-period COGS to reverse.
            $kind=$event['kind']==='refund'&&$source['source_id']<=$anchor?'refund_prior':$event['kind'];
            $digest=hash('sha256',json_encode([$source,$event],JSON_THROW_ON_ERROR));
            $old=$rows->get($id);
            if($old){
                if($gap)$this->fail();
                $this->assertEntry($old,$profile,$kind,$event['cost_minor'],$event['stock_after'],$event['value_after'],$digest);
                $rows->forget($id);
            }else{
                if(!$allowAppend)throw new OrderException('Mutasi inventory belum diposting.',409);
                $gap=true;
                $this->append($profile,$u,$id,$kind,$event['cost_minor'],$event['stock_after'],$event['value_after'],$digest);
                $added++;
            }
        }
        if($rows->isNotEmpty())$this->fail();
        return ['profile_id'=>(int)$profile->id,'posted'=>$added,'stock'=>$r['stock'],'value_minor'=>$r['value_minor'],'method'=>$r['method']];
    }

    private function fail(): never{throw new OrderException('Rantai jurnal inventory GL tidak konsisten.',409);}
    private function lines(string $kind,int $amount): array
    {
        return $kind==='refund_prior'?FinanceControlPolicy::pair('inventory','opening_equity',$amount):FinanceControlPolicy::inventory($kind,$amount);
    }
    private function digest(object $p,int $id,string $kind,int $amount,int $stock,int $value,string $source,array $lines): string
    {
        return hash('sha256',json_encode([(int)$p->store_id,(int)$p->id,$id,$kind,$amount,$stock,$value,$source,$lines],JSON_THROW_ON_ERROR));
    }
    private function append(object $p,User $u,int $id,string $kind,int $amount,int $stock,int $value,string $source): void
    {
        $lines=$this->lines($kind,$amount);
        DB::table(self::ENTRY)->insert(['store_id'=>$p->store_id,'profile_id'=>$p->id,'stock_ledger_id'=>$id,'actor_id'=>$u->id,
            'kind'=>$kind,'amount_minor'=>$amount,'stock_after'=>$stock,'value_after'=>$value,'lines'=>json_encode($lines,JSON_THROW_ON_ERROR),
            'digest'=>$this->digest($p,$id,$kind,$amount,$stock,$value,$source,$lines),'created_at'=>now()]);
    }
    private function assertEntry(object $row,object $p,string $kind,int $amount,int $stock,int $value,string $source): void
    {
        $lines=$this->lines($kind,$amount);
        if((int)$row->store_id!==(int)$p->store_id||(int)$row->profile_id!==(int)$p->id||$row->kind!==$kind||(int)$row->amount_minor!==$amount||
            (int)$row->stock_after!==$stock||(int)$row->value_after!==$value||$row->lines!==json_encode($lines,JSON_THROW_ON_ERROR)||
            !hash_equals($row->digest,$this->digest($p,(int)$row->stock_ledger_id,$kind,$amount,$stock,$value,$source,$lines)))$this->fail();
    }
}
