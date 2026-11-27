<?php
namespace App\Services;

use App\Models\{Customer,Order,Shift,User};
use Illuminate\Support\Facades\DB;

/** Approved full-credit order, external collection and exact reversal. No fake Payment rows. */
final class PosCreditSales
{
    private const ACC='pos_credit_accounts';
    private const ENT='pos_credit_entries';
    public static function digestOrder(Order $o): string
    {
        $items=$o->items()->orderBy('id')->limit(101)->with('modifiers')->get();
        if($items->isEmpty()||$items->count()>100)throw new OrderException('Batas item kredit.',409);
        $lines=$items->map(fn($i)=>[(int)$i->id,(int)$i->product_id,(int)$i->variant_id,(int)$i->quantity,$i->unit_price,$i->discount_amount,$i->subtotal,
            $i->modifiers->sortBy('id')->values()->map(fn($m)=>[(int)$m->modifier_option_id,$m->price])->all()])->all();
        return hash('sha256',json_encode([(int)$o->store_id,(int)$o->id,(int)$o->customer_id,(int)$o->shift_id,(int)$o->warehouse_id,
            $o->order_type,$o->total,$o->tax_amount,$o->service_charge,(int)$o->discount_id,$lines],JSON_THROW_ON_ERROR));
    }
    public function preview(User $u,int $id): array
    {
        if(!FinanceAuthorizations::canDraft($u))throw new OrderException('Akses kredit ditolak.',403);
        return DB::transaction(function()use($u,$id){
            $o=Order::where('store_id',$u->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();
            if($o->credit_state!==null||$o->status!=='pending'||$o->payment_status!=='unpaid'||!$o->customer_id||$o->payments()->exists())
                throw new OrderException('Order tidak memenuhi syarat kredit.',409);
            return ['order_id'=>$id,'customer_id'=>(int)$o->customer_id,'amount'=>$o->total,'source_digest'=>self::digestOrder($o)];
        });
    }
    private function account(User $u,int $id): object
    {
        $a=DB::table(self::ACC)->where('store_id',$u->store_id)->where('order_id',$id)->lockForUpdate()->first();
        if(!$a)throw new OrderException('Piutang POS tidak ditemukan.',409);return $a;
    }
    private function order(object $a): Order
    {
        $o=Order::withTrashed()->where('store_id',$a->store_id)->whereKey($a->order_id)->first();
        if(!$o||$o->trashed()||!hash_equals($a->source_digest,self::digestOrder($o))||(int)$o->customer_id!==(int)$a->customer_id||
            AccountingPolicy::minor($o->total)!==(int)$a->amount_minor+(int)$a->deposit_minor+(int)$a->noncash_minor||$o->payments()->exists()||$o->payment_status!=='unpaid')
            throw new OrderException('Bukti order kredit berubah.',409);
        return $o;
    }
    public function state(object $a,bool $verifyProjection=true): array
    {
        $o=$this->order($a);$entries=DB::table(self::ENT)->where('store_id',$a->store_id)->where('account_id',$a->id)->orderBy('id')->limit(1002)->get();
        $first=$entries->shift();
        if(!$first||$first->kind!=='issue'||(int)$first->authorization_id!==(int)$a->authorization_id)throw new OrderException('Jurnal pembukaan kredit hilang.',409);
        $this->verifiedLines($first);$events=[];
        foreach($entries as $r){$this->verifiedLines($r);$events[]=['id'=>(int)$r->id,'kind'=>$r->kind,'amount_minor'=>(int)$r->amount_minor,'reverses_id'=>$r->reverses_id===null?null:(int)$r->reverses_id];}
        try{$state=PosCreditPolicy::replay((int)$a->amount_minor,$events);}
        catch(\InvalidArgumentException){throw new OrderException('Histori kredit tidak konsisten.',409);}
        if($verifyProjection&&($o->credit_state!==$state['state']||$o->status!==($state['state']==='void'?'cancelled':'completed')))
            throw new OrderException('Proyeksi status kredit tidak cocok.',409);
        return $state;
    }
    public function plan(User $u,array $p,?int $except=null): array
    {
        if(DB::transactionLevel()<1||(int)$p['variant_key']!==0||(int)$p['amount_minor']<1)throw new OrderException('Scope kredit tidak valid.',409);
        $kind=$p['kind'];$id=(int)$p['subject_id'];$amount=(int)$p['amount_minor'];
        $deposit=(int)($p['credit_cash_minor']??0);
        $tenders=app(CreditTenderEvidence::class)->plan((int)$u->store_id,$p,$except);$noncash=CreditTenderPolicy::total($tenders);
        if(isset($p['provider_order_ref'])&&($kind!=='pos_credit_collection'||isset($p['credit_shift_id'])))throw new OrderException('Referensi provider tidak valid.',422);
        if($kind!=='pos_credit_issue'&&$deposit!==0)throw new OrderException('Uang muka hanya untuk penerbitan kredit.',422);
        if(DB::table('finance_authorizations')->where('store_id',$u->store_id)->whereIn('kind',['pos_credit_issue','pos_credit_collection','pos_credit_reverse','pos_credit_void'])
            ->whereIn('state',['pending','approved'])->when($except!==null,fn($q)=>$q->where('id','!=',$except))
            ->where(fn($q)=>$q->where('document_ref',$p['document_ref'])->orWhere('document_sha256',$p['document_sha256'])->orWhere(fn($x)=>$x->where('kind',$kind)->whereIn('kind',['pos_credit_issue','pos_credit_void','pos_credit_reverse'])->where('subject_id',$id)))->exists())
            throw new OrderException('Dokumen atau sumber kredit sudah dipakai.',409);
        if($kind==='pos_credit_issue'){
            if(!$u->checkPermissionTo('access_pos','web'))throw new OrderException('Izin POS wajib.',403);
            $o=Order::where('store_id',$u->store_id)->whereKey($id)->lockForUpdate()->firstOrFail();
            $shift=Shift::where('store_id',$u->store_id)->whereKey($o->shift_id)->lockForUpdate()->first();
            $customer=Customer::where('store_id',$u->store_id)->whereKey($o->customer_id)->lockForUpdate()->first();
            $due=$p['due_date']??null;
            if(!$shift||!$shift->isOpen()||!$customer||$o->credit_state!==null||$o->status!=='pending'||$o->payment_status!=='unpaid'||
                $o->payments()->exists()||($o->store->settings['kitchen_display_enabled']??false)&&$o->order_type!=='delivery'||
                $amount!==AccountingPolicy::minor($o->total)||!is_string($due)||$due<today()->toDateString()||$due>today()->addDays(365)->toDateString()||
                !is_string($p['source_digest']??null)||!hash_equals($p['source_digest'],self::digestOrder($o)))
                throw new OrderException('Order, shift, pelanggan, tanggal atau digest kredit tidak valid.',409);
            if(DB::table('accounting_entries')->where('store_id',$u->store_id)->where('order_id',$id)->exists())throw new OrderException('Jurnal tender sudah ada.',409);
            $limit=(int)config('mobile_checkout.pos_credit_limit_minor');$used=0;
            if($limit<1||$limit>FinanceControlPolicy::MAX)throw new OrderException('Limit kredit belum ditetapkan.',409);
            $rows=DB::table(self::ACC)->where('store_id',$u->store_id)->where('customer_id',$customer->id)->limit(101)->get();
            if($rows->count()>100)throw new OrderException('Batas histori kredit pelanggan.',409);
            foreach($rows as $a){$balance=$this->state($a)['outstanding_minor'];if($balance>$limit-$used)throw new OrderException('Limit kredit terlampaui.',409);$used+=$balance;}
            $external=DB::table('receivable_gl_entries')->where('store_id',$u->store_id)->where('customer_id',$customer->id)->where('kind','opening')->limit(2)->get();
            if($external->count()>1)throw new OrderException('Saldo awal piutang ganda.',409);
            foreach($external as $a){$balance=app(ReceivableGl::class)->balance($u,$a);if($balance>$limit-$used)throw new OrderException('Limit kredit terlampaui.',409);$used+=$balance;}
            if($deposit<0||$noncash>=$amount||$deposit>=$amount-$noncash)throw new OrderException('Uang muka harus lebih kecil dari tagihan.',422);
            $signed=CreditCashPolicy::movement('issue',$amount,$deposit,false);
            $drawer=app(CreditCashEvidence::class)->plan($u,$p,$signed,(int)$o->shift_id);
            if($amount-$deposit-$noncash>$limit-$used)throw new OrderException('Limit kredit pelanggan terlampaui.',409);
            return ['order'=>$o,'kind'=>'issue','deposit'=>$deposit,'noncash'=>$noncash,'tenders'=>$tenders,'signed'=>$signed,'drawer'=>$drawer,'lines'=>CreditTenderPolicy::issue($amount,AccountingPolicy::minor($o->tax_amount),AccountingPolicy::minor($o->service_charge),$deposit,$tenders)];
        }
        $original=null;
        if($kind==='pos_credit_reverse'){
            $original=DB::table(self::ENT)->where('store_id',$u->store_id)->where('id',$id)->where('kind','collection')->lockForUpdate()->first();
            if(!$original||(int)$original->amount_minor!==$amount||DB::table(self::ENT)->where('reverses_id',$id)->exists())throw new OrderException('Penerimaan awal tidak dapat direversal.',409);
            ProviderPayoutEvidence::guardCollection((int)$u->store_id,$id);
            $a=DB::table(self::ACC)->where('store_id',$u->store_id)->where('id',$original->account_id)->lockForUpdate()->first();
            if(!$a)throw new OrderException('Akun piutang hilang.',409);
        }else $a=$this->account($u,$id);
        $state=$this->state($a);$o=$this->order($a);
        if($state['state']==='void')throw new OrderException('Piutang telah dibatalkan.',409);
        if($kind==='pos_credit_collection'){
            if($amount>$state['outstanding_minor'])throw new OrderException('Penerimaan melebihi saldo.',409);
            $event='collection';$cash=($p['credit_shift_id']??null)!==null;
            $lines=FinanceControlPolicy::pair($cash?'cash':'collection_attestation_clearing','accounts_receivable',$amount);
        }elseif($kind==='pos_credit_reverse'){
            $event='collection_reverse';$originalAuth=DB::table('finance_authorizations')->where('id',$original->authorization_id)->first();
            $cash=$originalAuth?->credit_shift_id!==null;$lines=PosCreditPolicy::reversal($this->verifiedLines($original));
        }elseif($kind==='pos_credit_void'){
            if(!$u->checkPermissionTo('refund_orders','web'))throw new OrderException('Izin refund wajib.',403);
            if($amount!==(int)$a->amount_minor||$state['collected_minor']!==0)throw new OrderException('Reverse seluruh penerimaan dahulu.',409);
            $event='void';$initial=app(CreditTenderEvidence::class)->original($a);
            try{CreditTenderPolicy::refund($initial,$tenders);}
            catch(\InvalidArgumentException){throw new OrderException('Bukti pengembalian nonkas wajib sama dengan tender asli.',409);}
            $lines=PosCreditPolicy::reversal(CreditTenderPolicy::issue($amount+(int)$a->deposit_minor+(int)$a->noncash_minor,AccountingPolicy::minor($o->tax_amount),AccountingPolicy::minor($o->service_charge),(int)$a->deposit_minor,$initial));
        }else throw new OrderException('Jenis kredit tidak valid.',422);
        $signed=CreditCashPolicy::movement($event,$amount,(int)$a->deposit_minor,$cash??false);
        $drawer=app(CreditCashEvidence::class)->plan($u,$p,$signed);
        return ['account'=>$a,'order'=>$o,'kind'=>$event,'lines'=>$lines,'reverses_id'=>$original?->id,'signed'=>$signed,'drawer'=>$drawer,'tenders'=>$tenders];
    }
    public function post(User $u,object $auth): void
    {
        if($auth->state!=='approved'||(int)$auth->store_id!==(int)$u->store_id)throw new OrderException('Approval kredit tidak valid.',409);
        $p=$this->plan($u,(array)$auth,(int)$auth->id);$o=$p['order'];$kind=$p['kind'];
        if($kind==='issue'){
            $id=DB::table(self::ACC)->insertGetId(['store_id'=>$u->store_id,'order_id'=>$o->id,'customer_id'=>$o->customer_id,'authorization_id'=>$auth->id,
                'amount_minor'=>(int)$auth->amount_minor-$p['deposit']-$p['noncash'],'deposit_minor'=>$p['deposit'],'noncash_minor'=>$p['noncash'],'due_date'=>$auth->due_date,'source_digest'=>$auth->source_digest,'created_at'=>now()]);
        }else $id=(int)$p['account']->id;
        $row=['store_id'=>$u->store_id,'account_id'=>$id,'authorization_id'=>$auth->id,'actor_id'=>$u->id,'kind'=>$kind,'amount_minor'=>$auth->amount_minor,
            'reverses_id'=>$p['reverses_id']??null,'lines'=>json_encode($p['lines'],JSON_THROW_ON_ERROR),'created_at'=>now()];
        $row['digest']=$this->digest($row);$eid=DB::table(self::ENT)->insertGetId($row);
        app(CreditTenderEvidence::class)->append($auth,$p['tenders']);
        app(CreditCashEvidence::class)->append($u,$auth,$eid,$p['signed'],$p['drawer']);
        if($kind==='issue')app(OrderService::class)->issueCredit($o,$u);
        elseif($kind==='void')app(OrderService::class)->voidCredit($o,$u,$auth->reason);
        else{
            $a=DB::table(self::ACC)->where('id',$id)->first();$state=$this->state($a,false);
            DB::table('orders')->where('id',$o->id)->where('store_id',$u->store_id)->update(['credit_state'=>$state['state']]);
        }
        if(!ActivityLogger::log('finance','pos_credit_'.$kind,'Jurnal kredit POS '.$kind,$o,['entry_id'=>$eid],$u))throw new OrderException('Audit kredit gagal.',503);
    }
    private function digest(array $r): string
    {
        return hash('sha256',json_encode([(int)$r['store_id'],(int)$r['account_id'],(int)$r['authorization_id'],(int)$r['actor_id'],$r['kind'],
            (int)$r['amount_minor'],(int)$r['reverses_id'],$r['lines']],JSON_THROW_ON_ERROR));
    }
    public function verifiedLines(object $r): array
    {
        try{
            $a=DB::table(self::ACC)->where('store_id',$r->store_id)->where('id',$r->account_id)->first();
            $auth=DB::table('finance_authorizations')->where('store_id',$r->store_id)->where('id',$r->authorization_id)->where('state','approved')->first();
            $kind=match($r->kind){'issue'=>'pos_credit_issue','collection'=>'pos_credit_collection','collection_reverse'=>'pos_credit_reverse','void'=>'pos_credit_void',default=>throw new \InvalidArgumentException('Kind')};
            if(!$a||!$auth||$auth->kind!==$kind||(int)$auth->decided_by!==(int)$r->actor_id||(int)$auth->amount_minor!==(int)$r->amount_minor||
                (int)$auth->subject_id!==($r->kind==='collection_reverse'?(int)$r->reverses_id:(int)$a->order_id)||!hash_equals($r->digest,$this->digest((array)$r)))
                throw new \InvalidArgumentException('Authorization');
            FinanceAuthorizations::assertFingerprint($auth);
            $o=$this->order($a);$amount=(int)$r->amount_minor;$total=(int)$a->amount_minor;
            $deposit=(int)$a->deposit_minor;
            $initial=app(CreditTenderEvidence::class)->original($a);$noncash=CreditTenderPolicy::total($initial);
            $current=app(CreditTenderEvidence::class)->rows((array)$auth);
            app(CreditTenderEvidence::class)->verify($auth,$current);
            if($r->kind==='void')CreditTenderPolicy::refund($initial,$current);
            elseif($r->kind!=='issue'&&$current)throw new \InvalidArgumentException('Unexpected tender');
            $issue=CreditTenderPolicy::issue($total+$deposit+$noncash,AccountingPolicy::minor($o->tax_amount),AccountingPolicy::minor($o->service_charge),$deposit,$initial);
            if(($r->kind==='issue'&&($amount!==$total+$deposit+$noncash||(int)$auth->credit_cash_minor!==$deposit))||($r->kind==='void'&&$amount!==$total))throw new \InvalidArgumentException('Total');
            if($r->kind==='issue'&&((int)$a->authorization_id!==(int)$auth->id||$a->due_date!==$auth->due_date||$a->source_digest!==$auth->source_digest))throw new \InvalidArgumentException('Opening evidence');
            $cash=$auth->credit_shift_id!==null;
            if($r->kind==='collection_reverse'){
                $original=DB::table(self::ENT)->where('store_id',$r->store_id)->where('account_id',$r->account_id)->where('id',$r->reverses_id)->where('kind','collection')->first();
                if(!$original||(int)$original->amount_minor!==$amount)throw new \InvalidArgumentException('Original collection');
                $oa=DB::table('finance_authorizations')->where('id',$original->authorization_id)->first();
                if(!$oa||($oa->credit_shift_id!==null)!==$cash)throw new \InvalidArgumentException('Collection method mismatch');
            }
            $expected=match($r->kind){'issue'=>$issue,'void'=>PosCreditPolicy::reversal($issue),'collection'=>FinanceControlPolicy::pair($cash?'cash':'collection_attestation_clearing','accounts_receivable',$amount),
                'collection_reverse'=>FinanceControlPolicy::pair('accounts_receivable',$cash?'cash':'collection_attestation_clearing',$amount)};
            app(CreditCashEvidence::class)->verify($r,$auth,CreditCashPolicy::movement($r->kind,$amount,$deposit,$cash));
            if(json_decode($r->lines,true,512,JSON_THROW_ON_ERROR)!==$expected)throw new \InvalidArgumentException('Lines');
            return $expected;
        }catch(\InvalidArgumentException|\JsonException){throw new OrderException('Integritas jurnal kredit gagal.',409);}
    }
    public function aging(User $u): array
    {
        if(!FinanceAuthorizations::canRead($u))throw new OrderException('Akses kredit ditolak.',403);
        return DB::transaction(function()use($u){
            $rows=DB::table(self::ACC)->where('store_id',$u->store_id)->orderBy('id')->limit(201)->get();
            if($rows->count()>200)throw new OrderException('Batas aging kredit POS.',409);
            $out=[];$total=0;$asOf=today()->toDateString();
            foreach($rows as $a){
                $s=$this->state($a);if($s['outstanding_minor']>FinanceControlPolicy::MAX-$total)throw new OrderException('Batas saldo kredit.',409);
                $total+=$s['outstanding_minor'];$out[]=['order_id'=>(int)$a->order_id,'customer_id'=>(int)$a->customer_id,'due_date'=>$a->due_date,
                    'amount_minor'=>(int)$a->amount_minor,'deposit_minor'=>(int)$a->deposit_minor,'noncash_minor'=>(int)$a->noncash_minor,'gross_minor'=>(int)$a->amount_minor+(int)$a->deposit_minor+(int)$a->noncash_minor,'bucket'=>EntityLedgerPolicy::aging($asOf,$a->due_date,$s['outstanding_minor'])]+$s;
            }
            $entries=DB::table(self::ENT)->where('store_id',$u->store_id)->orderByDesc('id')->limit(101)->get();
            $recent=[];foreach($entries->take(100) as $e){$this->verifiedLines($e);$recent[]=['id'=>(int)$e->id,'kind'=>$e->kind,'amount_minor'=>(int)$e->amount_minor,'authorization_id'=>(int)$e->authorization_id,'reverses_id'=>$e->reverses_id===null?null:(int)$e->reverses_id];}
            return ['data'=>$out,'entries'=>$recent,'entries_truncated'=>$entries->count()>100,'as_of'=>$asOf,'total_minor'=>$total,'scope'=>'pos_credit_orders_only','settlement_verified'=>false];
        },3);
    }
}
