<?php
namespace App\Services;

use App\Models\{Store,User};
use Illuminate\Support\Facades\{DB,Http};

/** Real read-only GET Status integration. Sandbox only; never posts to GL or transfers funds. */
final class MidtransStatusEvidence
{
    private function collection(User $u,int $id,string $order,bool $lock=false): object
    {
        $r=DB::table('pos_credit_entries')->where('store_id',$u->store_id)->where('id',$id)->where('kind','collection')->when($lock,fn($q)=>$q->lockForUpdate())->first();
        if(!$r||DB::table('pos_credit_entries')->where('reverses_id',$id)->exists())throw new OrderException('Collection asli tidak tersedia.',409);
        app(PosCreditSales::class)->verifiedLines($r);
        $auth=DB::table('finance_authorizations')->where('store_id',$u->store_id)->where('id',$r->authorization_id)->first();
        if(!$auth||$auth->credit_shift_id!==null||$auth->document_ref!==strtoupper($order))throw new OrderException('Referensi provider tidak cocok dengan bukti collection.',409);
        return $r;
    }
    public function verify(User $u,int $entry,string $order): array
    {
        if(!FinanceAuthorizations::canDraft($u)||!$u->hasRole('owner'))throw new OrderException('Akses provider ditolak.',403);
        $merchant=(string)config('mobile_checkout.midtrans_merchant_id');$key=(string)config('mobile_checkout.midtrans_server_key');
        if(!config('mobile_checkout.midtrans_status_enabled')||(int)config('mobile_checkout.midtrans_store_id')!==(int)$u->store_id||
            $merchant===''||strlen($merchant)>80||$key===''||!preg_match('/\A[A-Za-z0-9._-]{1,80}\z/',$order))
            throw new OrderException('Merchant sandbox belum dikonfigurasi secara sah.',409);
        $source=$this->collection($u,$entry,$order);$amount=(int)$source->amount_minor;
        try{
            // Host and method fixed; no redirect, no caller URL, no provider secret in logs.
            $response=Http::withBasicAuth($key,'')->acceptJson()->withOptions(['allow_redirects'=>false,'verify'=>true])
                ->connectTimeout(3)->timeout(10)->get('https://api.sandbox.midtrans.com/v2/'.rawurlencode($order).'/status');
            if(!$response->successful()||strlen($response->body())>65536)throw new \RuntimeException('Provider unavailable');
            $raw=$response->json();if(!is_array($raw))throw new \RuntimeException('Response invalid');
            $proof=MidtransStatusPolicy::verify($raw,$order,$merchant,$amount,$key);
            $hash=hash('sha256',$response->body());
        }catch(\Throwable){throw new OrderException('Status provider belum dapat diverifikasi; tidak ada posting baru.',409);}
        return DB::transaction(function()use($u,$entry,$order,$amount,$proof,$hash){
            $u=PosWriteGuard::operator($u);$s=Store::whereKey($u->store_id)->lockForUpdate()->firstOrFail();$u->setRelation('store',$s);
            if(!FinanceAuthorizations::canDraft($u)||!$u->hasRole('owner')||!config('mobile_checkout.midtrans_status_enabled')||
                (int)config('mobile_checkout.midtrans_store_id')!==(int)$u->store_id||
                (string)config('mobile_checkout.midtrans_merchant_id')!==$proof['merchant_id'])throw new OrderException('Scope provider berubah.',409);
            $r=$this->collection($u,$entry,$order,true);
            if((int)$r->amount_minor!==$amount)throw new OrderException('Nilai collection berubah.',409);
            $prior=DB::table('provider_status_evidence')->where('collection_entry_id',$entry)->first();
            if($prior){
                if((int)$prior->store_id!==(int)$u->store_id||$prior->provider_transaction_id!==$proof['provider_transaction_id']||
                    $prior->provider_order_id!==$order||$prior->merchant_id!==$proof['merchant_id']||(int)$prior->amount_minor!==$amount)
                    throw new OrderException('Bukti provider berbeda.',409);
                return $this->project($prior)+['replayed'=>true];
            }
            if(DB::table('provider_status_evidence')->where('provider','midtrans')->where('environment','sandbox')->where('merchant_id',$proof['merchant_id'])
                ->where(fn($q)=>$q->where('provider_transaction_id',$proof['provider_transaction_id'])->orWhere('provider_order_id',$order))->exists())
                throw new OrderException('Transaksi provider sudah digunakan.',409);
            $id=DB::table('provider_status_evidence')->insertGetId($proof+['store_id'=>$u->store_id,'collection_entry_id'=>$entry,
                'actor_id'=>$u->id,'provider'=>'midtrans','environment'=>'sandbox','response_digest'=>$hash,'created_at'=>now()]);
            if(!ActivityLogger::log('finance','provider_status_observed','Status sandbox diverifikasi',null,['evidence_id'=>$id],$u))throw new OrderException('Audit provider gagal.',503);
            return $this->project(DB::table('provider_status_evidence')->where('id',$id)->first())+['replayed'=>false];
        },3);
    }
    private function project(object $r): array
    {
        return ['id'=>(int)$r->id,'collection_entry_id'=>(int)$r->collection_entry_id,'provider'=>$r->provider,'environment'=>$r->environment,
            'provider_order_id'=>$r->provider_order_id,'provider_transaction_id'=>$r->provider_transaction_id,'amount_minor'=>(int)$r->amount_minor,
            'transaction_status'=>$r->transaction_status,'settlement_time'=>$r->settlement_time,'observed_at'=>$r->created_at,
            'provider_sandbox_transaction_verified'=>true,'production_settlement_verified'=>false,'bank_payout_verified'=>false];
    }
    public function listing(User $u): array
    {
        if(!FinanceAuthorizations::canRead($u))throw new OrderException('Akses provider ditolak.',403);
        $rows=DB::table('provider_status_evidence')->where('store_id',$u->store_id)->orderByDesc('id')->limit(101)->get();
        return ['data'=>$rows->take(100)->map(fn($r)=>$this->project($r))->values()->all(),'truncated'=>$rows->count()>100];
    }
}
