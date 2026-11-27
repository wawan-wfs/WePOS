<?php
namespace App\Services;

use App\Models\{Store,User};
use Illuminate\Support\Facades\{DB,Http};

/** Real read-only GET Status. Explicitly separate sandbox and production; no payout or GL write. */
final class MidtransStatusEvidence
{
    private static function settings(User $u): array
    {
        $env=(string)config('mobile_checkout.midtrans_environment','sandbox');
        if(!config('mobile_checkout.midtrans_status_enabled')||!in_array($env,['sandbox','production'],true)||
            ($env==='production'&&!config('mobile_checkout.midtrans_production_status_enabled')))
            throw new OrderException('Verifikasi status provider belum diizinkan.',409);
        $prefix=$env==='production'?'midtrans_production_':'midtrans_';
        $merchant=(string)config('mobile_checkout.'.$prefix.'merchant_id');$key=(string)config('mobile_checkout.'.$prefix.'server_key');
        if((int)config('mobile_checkout.'.$prefix.'store_id')!==(int)$u->store_id||$merchant===''||strlen($merchant)>80||$key==='')
            throw new OrderException('Merchant belum dikonfigurasi secara sah.',409);
        return ['environment'=>$env,'merchant'=>$merchant,'key'=>$key,'host'=>$env==='production'?'https://api.midtrans.com':'https://api.sandbox.midtrans.com'];
    }
    public static function available(User $u): bool
    {
        try{self::settings($u);return true;}catch(OrderException){return false;}
    }
    private function collection(User $u,int $id,string $order,bool $lock=false): object
    {
        $r=DB::table('pos_credit_entries')->where('store_id',$u->store_id)->where('id',$id)->where('kind','collection')->when($lock,fn($q)=>$q->lockForUpdate())->first();
        if(!$r||DB::table('pos_credit_entries')->where('reverses_id',$id)->exists())throw new OrderException('Collection asli tidak tersedia.',409);
        app(PosCreditSales::class)->verifiedLines($r);
        $auth=DB::table('finance_authorizations')->where('store_id',$u->store_id)->where('id',$r->authorization_id)->first();
        if(!$auth||$auth->credit_shift_id!==null||($auth->provider_order_ref??$auth->document_ref)!==$order)throw new OrderException('Referensi provider tidak cocok dengan bukti collection.',409);
        return $r;
    }
    public function verify(User $u,int $entry,string $order): array
    {
        if(!FinanceAuthorizations::canDraft($u)||!$u->hasRole('owner'))throw new OrderException('Akses provider ditolak.',403);
        $settings=self::settings($u);$merchant=$settings['merchant'];$key=$settings['key'];$env=$settings['environment'];
        if(!preg_match('/\A[A-Za-z0-9._-]{1,80}\z/',$order))throw new OrderException('Referensi provider tidak valid.',422);
        $source=$this->collection($u,$entry,$order);$amount=(int)$source->amount_minor;
        try{
            // Host and method fixed; no redirect, no caller URL, no provider secret in logs.
            $response=Http::withBasicAuth($key,'')->acceptJson()->withOptions(['allow_redirects'=>false,'verify'=>true])
                ->connectTimeout(3)->timeout(10)->get($settings['host'].'/v2/'.rawurlencode($order).'/status');
            if(!$response->successful()||strlen($response->body())>65536)throw new \RuntimeException('Provider unavailable');
            $raw=$response->json();if(!is_array($raw))throw new \RuntimeException('Response invalid');
            $proof=MidtransStatusPolicy::verify($raw,$order,$merchant,$amount,$key);
            $hash=hash('sha256',$response->body());
        }catch(\Throwable){throw new OrderException('Status provider belum dapat diverifikasi; tidak ada posting baru.',409);}
        return DB::transaction(function()use($u,$entry,$order,$amount,$proof,$hash,$settings,$env){
            $u=PosWriteGuard::operator($u);$s=Store::whereKey($u->store_id)->lockForUpdate()->firstOrFail();$u->setRelation('store',$s);
            if(!FinanceAuthorizations::canDraft($u)||!$u->hasRole('owner')||self::settings($u)!==$settings)throw new OrderException('Scope provider berubah.',409);
            $r=$this->collection($u,$entry,$order,true);
            if((int)$r->amount_minor!==$amount)throw new OrderException('Nilai collection berubah.',409);
            $prior=DB::table('provider_status_evidence')->where('collection_entry_id',$entry)->first();
            if($prior){
                if((int)$prior->store_id!==(int)$u->store_id||$prior->environment!==$env||$prior->provider_transaction_id!==$proof['provider_transaction_id']||
                    $prior->provider_order_id!==$order||$prior->merchant_id!==$proof['merchant_id']||(int)$prior->amount_minor!==$amount)
                    throw new OrderException('Bukti provider berbeda.',409);
                return $this->project($prior)+['replayed'=>true];
            }
            if(DB::table('provider_status_evidence')->where('provider','midtrans')->where('environment',$env)->where('merchant_id',$proof['merchant_id'])
                ->where(fn($q)=>$q->where('provider_transaction_id',$proof['provider_transaction_id'])->orWhere('provider_order_id',$order))->exists())
                throw new OrderException('Transaksi provider sudah digunakan.',409);
            $id=DB::table('provider_status_evidence')->insertGetId($proof+['store_id'=>$u->store_id,'collection_entry_id'=>$entry,
                'actor_id'=>$u->id,'provider'=>'midtrans','environment'=>$env,'response_digest'=>$hash,'created_at'=>now()]);
            if(!ActivityLogger::log('finance','provider_status_observed','Status provider diamati pada lingkungan '.$env,null,['evidence_id'=>$id],$u))throw new OrderException('Audit provider gagal.',503);
            return $this->project(DB::table('provider_status_evidence')->where('id',$id)->first())+['replayed'=>false];
        },3);
    }
    private function project(object $r): array
    {
        return ['id'=>(int)$r->id,'collection_entry_id'=>(int)$r->collection_entry_id,'provider'=>$r->provider,'environment'=>$r->environment,
            'provider_order_id'=>$r->provider_order_id,'provider_transaction_id'=>$r->provider_transaction_id,'amount_minor'=>(int)$r->amount_minor,
            'transaction_status'=>$r->transaction_status,'settlement_time'=>$r->settlement_time,'observed_at'=>$r->created_at,
            'provider_sandbox_transaction_verified'=>$r->environment==='sandbox','production_transaction_status_verified'=>$r->environment==='production',
            'production_settlement_verified'=>false,'bank_payout_verified'=>false,'historical_observation_only'=>true];
    }
    public function listing(User $u): array
    {
        if(!FinanceAuthorizations::canRead($u))throw new OrderException('Akses provider ditolak.',403);
        $rows=DB::table('provider_status_evidence')->where('store_id',$u->store_id)->orderByDesc('id')->limit(101)->get();
        return ['data'=>$rows->take(100)->map(fn($r)=>$this->project($r))->values()->all(),'truncated'=>$rows->count()>100];
    }
}
