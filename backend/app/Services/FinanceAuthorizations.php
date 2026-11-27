<?php
namespace App\Services;

use App\Models\{Product,Store,StockLedger,User};
use Illuminate\Support\Facades\DB;

/** Two-person authorization, effective on approval only. Credit is a document register, not payable settlement. */
final class FinanceAuthorizations
{
    public static function canRead(User $u): bool
    {
        return $u->is_active&&$u->store?->is_active&&$u->checkPermissionTo('view_finance','web');
    }
    public static function canDraft(User $u): bool
    {
        return self::canRead($u)&&$u->checkPermissionTo('manage_expenses','web');
    }
    private function flag(string $kind): bool
    {
        return match($kind){'standard_cost'=>(bool)config('mobile_checkout.standard_cost_enabled'),
            'supplier_credit'=>(bool)config('mobile_checkout.supplier_credit_enabled'),
            'supplier_invoice'=>(bool)config('mobile_checkout.supplier_payable_enabled'),
            'supplier_invoice_partial'=>(bool)config('mobile_checkout.supplier_payable_enabled')&&(bool)config('mobile_checkout.partial_invoice_enabled'),
            'supplier_payment'=>(bool)config('mobile_checkout.supplier_payment_enabled'),
            'supplier_expense_credit'=>(bool)config('mobile_checkout.invoice_expense_credit_enabled')&&(bool)config('mobile_checkout.supplier_payable_enabled'),
            'supplier_expense_reverse','supplier_expense_debit_rev'=>true,
            'supplier_expense_debit'=>(bool)config('mobile_checkout.invoice_debit_adjustment_enabled')&&(bool)config('mobile_checkout.supplier_payable_enabled'),
            'inventory_opening'=>(bool)config('mobile_checkout.inventory_gl_enabled'),
            'receivable_opening','receivable_collection'=>(bool)config('mobile_checkout.receivable_gl_enabled'),
            'entity_opening'=>(bool)config('mobile_checkout.entity_gl_enabled'),
            'ap_bank_match','ar_bank_match'=>(bool)config('mobile_checkout.bank_document_matching_enabled'),
            'provider_payout'=>(bool)config('mobile_checkout.provider_payout_enabled'),
            'provider_payout_rev','bank_match_reverse','pos_credit_reverse','pos_credit_void'=>true,
            'historical_tender'=>(bool)config('mobile_checkout.historical_tender_enabled'),
            'warehouse_history_open'=>(bool)config('mobile_checkout.warehouse_historical_sales_enabled'),
            'warehouse_history_v2'=>(bool)config('mobile_checkout.warehouse_historical_transactions_enabled'),
            'pos_credit_issue','pos_credit_collection'=>(bool)config('mobile_checkout.pos_credit_enabled'),default=>false};
    }

    public function draft(User $u,array $input): array
    {
        return DB::transaction(function()use($u,$input){
            $u=$this->lock($u);$kind=$input['kind'];$id=(int)$input['subject_id'];$v=(int)($input['variant_key']??0);
            if(!$this->flag($kind))throw new OrderException('Pilot finansial nonaktif.',409);
            $key=strtolower($input['request_key']);$ref=strtoupper(trim($input['document_ref']));$digest=strtolower($input['document_sha256']);
            try{$amount=AccountingPolicy::minor($input['amount']);}
            catch(\InvalidArgumentException){throw new OrderException('Nilai dokumen tidak valid.',422);}
            $payload=['kind'=>$kind,'subject_id'=>$id,'variant_key'=>$v,'document_ref'=>$ref,'document_sha256'=>$digest,'amount_minor'=>$amount,'reason'=>trim($input['reason'])];
            if(array_key_exists('invoice_lines',$input)){
                if(!in_array($kind,['supplier_invoice','supplier_invoice_partial'],true))throw new OrderException('Baris invoice hanya untuk invoice.',422);
                $lines=array_map(fn($l)=>['ledger_id'=>(int)$l['ledger_id'],'quantity'=>(int)$l['quantity'],'unit_minor'=>(int)$l['unit_minor']],$input['invoice_lines']);
                usort($lines,fn($x,$y)=>$x['ledger_id']<=>$y['ledger_id']);
                $payload['invoice_lines']=json_encode($lines,JSON_THROW_ON_ERROR);
            }
            if(isset($input['credit_allocations'])){
                if($kind!=='supplier_credit')throw new OrderException('Alokasi hanya untuk kredit supplier.',422);
                $rows=array_map(fn($l)=>['invoice_id'=>(int)$l['invoice_id'],'return_ledger_id'=>(int)$l['return_ledger_id'],'quantity'=>(int)$l['quantity']],$input['credit_allocations']);
                usort($rows,fn($a,$b)=>[$a['invoice_id'],$a['return_ledger_id']]<=>[$b['invoice_id'],$b['return_ledger_id']]);
                $payload['credit_allocations']=json_encode($rows,JSON_THROW_ON_ERROR);
            }
            if(in_array($kind,['supplier_invoice_partial','supplier_expense_credit','supplier_expense_reverse','supplier_expense_debit','supplier_expense_debit_rev'],true)){
                $payload['tax_minor']=(int)($input['tax_minor']??0);$payload['freight_minor']=(int)($input['freight_minor']??0);
            }
            if($kind==='inventory_opening'){
                $payload['valuation_method']=$input['valuation_method']??null;$payload['source_digest']=$input['source_digest']??null;
            }
            if($kind==='entity_opening'){
                $lines=array_map(fn($l)=>['account'=>$l['account'],'debit'=>(int)$l['debit'],'credit'=>(int)$l['credit']],$input['opening_lines']??[]);
                usort($lines,fn($x,$y)=>strcmp($x['account'],$y['account']));$payload['opening_lines']=json_encode($lines,JSON_THROW_ON_ERROR);
            }
            if(in_array($kind,['warehouse_history_open','warehouse_history_v2'],true)){
                $payload['warehouse_mapping']=json_encode($input['warehouse_mapping']??[],JSON_THROW_ON_ERROR);
                $payload['warehouse_physical']=json_encode($input['warehouse_physical']??[],JSON_THROW_ON_ERROR);
                $payload['warehouse_default_id']=(int)($input['warehouse_default_id']??0);$payload['source_digest']=$input['source_digest']??null;
            }
            if($kind==='historical_tender')$payload['source_digest']=$input['source_digest']??null;
            if($kind==='pos_credit_issue'){$payload['source_digest']=$input['source_digest']??null;$payload['due_date']=$input['due_date']??null;}
            if($kind==='receivable_opening'&&isset($input['due_date']))$payload['due_date']=$input['due_date'];
            if(isset($input['credit_shift_id'])||isset($input['credit_cash_minor'])){
                if(!in_array($kind,['pos_credit_issue','pos_credit_collection','pos_credit_reverse','pos_credit_void'],true))throw new OrderException('Kas hanya untuk kredit POS.',422);
                if(isset($input['credit_shift_id']))$payload['credit_shift_id']=(int)$input['credit_shift_id'];
                if(isset($input['credit_cash_minor']))$payload['credit_cash_minor']=(int)$input['credit_cash_minor'];
            }
            if(isset($input['provider_order_ref'])){
                if($kind!=='pos_credit_collection'||isset($payload['credit_shift_id'])||!preg_match('/\A[A-Za-z0-9._-]{1,80}\z/',$input['provider_order_ref']))
                    throw new OrderException('Referensi provider hanya untuk collection eksternal.',422);
                $payload['provider_order_ref']=$input['provider_order_ref'];
            }
            if(isset($input['credit_noncash_tenders'])){
                if(!in_array($kind,['pos_credit_issue','pos_credit_void'],true))throw new OrderException('Tender hanya untuk issue atau void.',422);
                try{$payload['credit_noncash_tenders']=json_encode(CreditTenderPolicy::normalize(array_map(fn($r)=>['method'=>$r['method'],'amount_minor'=>(int)$r['amount_minor'],'reference'=>$r['reference'],'document_sha256'=>$r['document_sha256']],$input['credit_noncash_tenders'])),JSON_THROW_ON_ERROR);}
                catch(\InvalidArgumentException){throw new OrderException('Bukti tender tidak valid.',422);}
            }
            if(in_array($kind,['provider_payout','provider_payout_rev'],true)){$payload['payout_net_minor']=(int)($input['payout_net_minor']??0);$payload['payout_fee_minor']=(int)($input['payout_fee_minor']??0);}
            $hash=FinanceRequestFingerprint::hash($payload);
            $old=DB::table('finance_authorizations')->where('store_id',$u->store_id)->where('requested_by',$u->id)->where('request_key',$key)->first();
            if($old){self::assertFingerprint($old);if(!hash_equals($old->request_hash,$hash))throw new OrderException('Kunci dokumen sudah dipakai.',409);return $this->project($old);}
            $supplier=$this->validate($u,$payload+['requested_by'=>$u->id]);
            $id=DB::table('finance_authorizations')->insertGetId($payload+['store_id'=>$u->store_id,'supplier_id'=>$supplier,
                'requested_by'=>$u->id,'state'=>'pending','request_key'=>$key,'request_hash'=>$hash,'created_at'=>now()]);
            $this->audit($u,$id,'requested');
            return $this->project(DB::table('finance_authorizations')->where('id',$id)->first());
        },3);
    }

    public function decide(User $u,int $id,string $decision,string $reason): array
    {
        return DB::transaction(function()use($u,$id,$decision,$reason){
            $u=$this->lock($u);$r=DB::table('finance_authorizations')->where('store_id',$u->store_id)->where('id',$id)->lockForUpdate()->first();
            if(!$r)throw new OrderException('Dokumen tidak ditemukan.',404);
            self::assertFingerprint($r);
            $own=(int)$r->requested_by===(int)$u->id;
            $state=match($decision){'approve'=>'approved','reject'=>'rejected','cancel'=>'cancelled',default=>throw new OrderException('Keputusan tidak valid.',422)};
            if(trim($reason)===''||($decision==='cancel'?!$own:($own||!$u->hasRole('owner'))))throw new OrderException('Keputusan memerlukan operator berwenang berbeda.',403);
            if($r->state===$state&&(int)$r->decided_by===(int)$u->id&&$r->decision_reason===trim($reason))return $this->project($r);
            if($r->state!=='pending')throw new OrderException('Dokumen sudah terminal.',409);
            if($decision==='approve'){
                if(!$this->flag($r->kind))throw new OrderException('Pilot finansial nonaktif.',409);
                $supplier=$this->validate($u,(array)$r,$id);
                if($supplier!=$r->supplier_id)throw new OrderException('Scope dokumen berubah.',409);
            }
            DB::table('finance_authorizations')->where('id',$id)->where('state','pending')->update([
                'state'=>$state,'decided_by'=>$u->id,'decided_at'=>now(),'decision_reason'=>trim($reason)]);
            if($state==='approved'&&in_array($r->kind,['supplier_invoice','supplier_invoice_partial'],true)){
                $approved=DB::table('finance_authorizations')->where('id',$id)->first();
                app(ProcurementAccounts::class)->invoice($u,$approved,app(ReceiptEvidence::class)->batch((int)$u->store_id,(int)$r->subject_id));
            }
            if($state==='approved'&&$r->kind==='supplier_payment'){
                app(ProcurementAccounts::class)->payment($u,DB::table('finance_authorizations')->where('id',$id)->first());
            }
            if($state==='approved'&&$r->kind==='inventory_opening')app(InventoryGl::class)->open($u,DB::table('finance_authorizations')->where('id',$id)->first());
            if($state==='approved'&&in_array($r->kind,['receivable_opening','receivable_collection'],true))app(ReceivableGl::class)->post($u,DB::table('finance_authorizations')->where('id',$id)->first());
            if($state==='approved'&&in_array($r->kind,['entity_opening','ap_bank_match','ar_bank_match','bank_match_reverse'],true))app(EntityLedger::class)->post($u,DB::table('finance_authorizations')->where('id',$id)->first());
            if($state==='approved'&&in_array($r->kind,['pos_credit_issue','pos_credit_collection','pos_credit_reverse','pos_credit_void'],true))app(PosCreditSales::class)->post($u,DB::table('finance_authorizations')->where('id',$id)->first());
            if($state==='approved'&&$r->kind==='historical_tender')app(AccountingJournal::class)->historical($u,DB::table('finance_authorizations')->where('id',$id)->first());
            if($state==='approved'&&in_array($r->kind,['supplier_expense_credit','supplier_expense_reverse','supplier_expense_debit','supplier_expense_debit_rev'],true))app(ProcurementAccounts::class)->expenseCorrection($u,DB::table('finance_authorizations')->where('id',$id)->first());
            if($state==='approved'&&$r->kind==='warehouse_history_open')app(WarehouseHistoricalSales::class)->post($u,DB::table('finance_authorizations')->where('id',$id)->first());
            if($state==='approved'&&in_array($r->kind,['provider_payout','provider_payout_rev'],true))app(ProviderPayoutEvidence::class)->post($u,DB::table('finance_authorizations')->where('id',$id)->first());
            if($state==='approved'&&$r->kind==='warehouse_history_v2')app(WarehouseHistoricalTransactions::class)->post($u,DB::table('finance_authorizations')->where('id',$id)->first());
            $this->audit($u,$id,$state);
            return $this->project(DB::table('finance_authorizations')->where('id',$id)->first());
        },3);
    }

    private function lock(User $u): User
    {
        $u=PosWriteGuard::operator($u);
        $s=Store::whereKey($u->store_id)->lockForUpdate()->firstOrFail();$u->setRelation('store',$s);
        if(!self::canDraft($u)||$s->currency!=='IDR')throw new OrderException('Akses finansial tidak diizinkan.',403);
        return $u;
    }

    private function validate(User $u,array $p,?int $except=null): ?int
    {
        if(trim($p['reason'])===''||!preg_match('/\A[A-Z0-9][A-Z0-9 ._\/-]{0,79}\z/',$p['document_ref'])||!preg_match('/\A[a-f0-9]{64}\z/',$p['document_sha256']))
            throw new OrderException('Referensi dan SHA-256 dokumen wajib.',422);
        if($p['kind']==='warehouse_history_v2'){app(WarehouseHistoricalTransactions::class)->plan($u,$p,$except);return null;}
        if($p['kind']==='warehouse_history_open'){app(WarehouseHistoricalSales::class)->plan($u,$p,$except);return null;}
        if(in_array($p['kind'],['provider_payout','provider_payout_rev'],true)){app(ProviderPayoutEvidence::class)->plan($u,$p,$except);return null;}
        if($p['kind']==='historical_tender'){app(HistoricalTender::class)->plan($u,$p,$except);return null;}
        if(in_array($p['kind'],['pos_credit_issue','pos_credit_collection','pos_credit_reverse','pos_credit_void'],true)){app(PosCreditSales::class)->plan($u,$p,$except);return null;}
        if(in_array($p['kind'],['entity_opening','ap_bank_match','ar_bank_match','bank_match_reverse'],true)){app(EntityLedger::class)->plan($u,$p,$except);return null;}
        if(in_array($p['kind'],['receivable_opening','receivable_collection'],true)){app(ReceivableGl::class)->validate($u,$p,$except);return null;}
        if($p['kind']==='inventory_opening'){app(InventoryGl::class)->openingPlan($u,$p);return null;}
        if($p['kind']==='standard_cost'){
            $product=Product::where('store_id',$u->store_id)->whereKey($p['subject_id'])->lockForUpdate()->firstOrFail();
            $v=(int)$p['variant_key'];
            if(!$product->is_active||!$product->track_stock||(VariantStock::isVariant($product)?(!$v||!$product->variants()->whereKey($v)->where('is_active',true)->exists()):$v!==0))
                throw new OrderException('Scope standar biaya tidak valid.',409);
            return null;
        }
        if(in_array($p['kind'],['supplier_expense_debit','supplier_expense_debit_rev'],true))return app(InvoiceDebitAdjustments::class)->plan($u,$p,$except)['supplier_id'];
        if(in_array($p['kind'],['supplier_expense_credit','supplier_expense_reverse'],true))return app(InvoiceExpenseCredits::class)->plan($u,$p,$except)['supplier_id'];
        if($p['kind']==='supplier_invoice_partial')return app(PartialInvoices::class)->plan($u,$p,$except)['supplier_id'];
        if($p['kind']==='supplier_invoice'){
            if((int)$p['variant_key']!==0)throw new OrderException('Invoice harus merujuk batch penerimaan.',422);
            $receipt=app(ReceiptEvidence::class)->batch((int)$u->store_id,(int)$p['subject_id']);
            try{ProcurementPostingPolicy::invoice($receipt['total_minor'],(int)$p['amount_minor']);}
            catch(\InvalidArgumentException){throw new OrderException('Invoice harus sama dengan nilai batch penerimaan.',409);}
            if(($p['invoice_lines']??null)!==null||config('mobile_checkout.invoice_line_matching_enabled')){
                try{FinanceControlPolicy::matchInvoice($receipt['lines'],json_decode($p['invoice_lines']??'[]',true,512,JSON_THROW_ON_ERROR),(int)$p['amount_minor']);}
                catch(\InvalidArgumentException|\JsonException){throw new OrderException('Setiap baris invoice harus sama dengan bukti penerimaan.',409);}
            }
            if(DB::table('finance_authorizations')->where('store_id',$u->store_id)->whereIn('kind',['supplier_invoice','supplier_invoice_partial'])->whereIn('state',['pending','approved'])
                ->when($except!==null,fn($q)=>$q->where('id','!=',$except))
                ->where(fn($q)=>$q->where('subject_id',$p['subject_id'])->orWhere(fn($x)=>$x->where('supplier_id',$receipt['supplier_id'])->where('document_ref',$p['document_ref'])))->exists())
                throw new OrderException('Invoice atau batch sudah dipakai.',409);
            return $receipt['supplier_id'];
        }
        if($p['kind']==='supplier_payment'){
            if((int)$p['variant_key']!==0||(int)$p['amount_minor']<1)throw new OrderException('Bukti pembayaran tidak valid.',422);
            $invoice=app(ProcurementAccounts::class)->invoiceForPayment($u,(int)$p['subject_id'],(int)$p['amount_minor']);
            if(DB::table('finance_authorizations')->where('store_id',$u->store_id)->where('kind','supplier_payment')
                ->whereIn('state',['pending','approved'])->when($except!==null,fn($q)=>$q->where('id','!=',$except))
                ->where('supplier_id',$invoice->supplier_id)->where(fn($q)=>$q->where('document_ref',$p['document_ref'])->orWhere('document_sha256',$p['document_sha256']))->exists())
                throw new OrderException('Bukti pembayaran sudah digunakan.',409);
            return (int)$invoice->supplier_id;
        }
        if($p['kind']!=='supplier_credit'||(int)$p['variant_key']!==0)throw new OrderException('Jenis dokumen tidak valid.',422);
        $r=DB::table('supplier_return_batches')->where('store_id',$u->store_id)->where('id',$p['subject_id'])->where('state','approved')->lockForUpdate()->first();
        if(!$r)throw new OrderException('Bukti retur disetujui wajib.',409);
        $e=json_decode($r->evidence,true,512,JSON_THROW_ON_ERROR);$total=0;
        try{
            if(empty($e['lines'])||($e['settlement_recorded']??null)!==false)throw new \InvalidArgumentException('Missing return');
            $seen=[];
            foreach($e['lines'] as $l){
                $id=(int)$l['return_ledger_id'];$qty=(int)$l['quantity'];
                $m=StockLedger::where('store_id',$u->store_id)->whereKey($id)->first();
                if(isset($seen[$id])||!$m||$m->type!=='out'||$m->reference_type!=='supplier_return_batch'||(int)$m->reference_id!==(int)$r->id||
                    (int)$m->product_id!==(int)$l['product_id']||(int)$m->variant_id!==(int)$l['variant_id']||(int)$m->quantity!==-$qty||
                    AccountingPolicy::minor($m->unit_cost)!==AccountingPolicy::minor($l['unit_cost']))throw new \InvalidArgumentException('Ledger mismatch');
                $seen[$id]=true;$value=AccountingPolicy::extendedCost(AccountingPolicy::minor($l['unit_cost']),$qty);
                if($value>AccountingPolicy::MAX-$total)throw new \InvalidArgumentException('Overflow');$total+=$value;
            }
            if($total!==AccountingPolicy::minor($e['reference_value']))throw new \InvalidArgumentException('Value mismatch');
            AccountingPolicy::credit($total,(int)$p['amount_minor'],$p['document_ref'],$p['document_sha256']);
        }catch(\InvalidArgumentException){throw new OrderException('Nilai atau bukti kredit supplier tidak valid.',409);}
        // One pending/approved credit document per return; no partial-document accumulation yet.
        if(DB::table('finance_authorizations')->where('store_id',$u->store_id)->where('kind','supplier_credit')
            ->whereIn('state',['pending','approved'])->when($except!==null,fn($q)=>$q->where('id','!=',$except))
            ->where(fn($q)=>$q->where('subject_id',$r->id)->orWhere(fn($x)=>$x->where('supplier_id',$r->supplier_id)->where('document_ref',$p['document_ref'])))->exists())
            throw new OrderException('Dokumen kredit atau retur sudah digunakan.',409);
        if(($p['credit_allocations']??null)!==null)app(PartialCreditAllocations::class)->plan($u,$p,$except);
        return (int)$r->supplier_id;
    }

    public static function assertFingerprint(object $r): void
    {
        if(!is_string($r->request_hash)||!hash_equals($r->request_hash,FinanceRequestFingerprint::hash((array)$r)))
            throw new OrderException('Fingerprint dokumen tidak cocok.',409);
    }
    public function verifyApproved(User $u,object $r): void
    {
        self::assertFingerprint($r);
        if(DB::transactionLevel()<1||$r->state!=='approved'||(int)$r->store_id!==(int)$u->store_id||
            $this->validate($u,(array)$r,(int)$r->id)!=(int)$r->supplier_id)throw new OrderException('Bukti persetujuan berubah.',409);
    }

    private function audit(User $u,int $id,string $action): void
    {
        if(!ActivityLogger::log('finance','authorization_'.$action,'Bukti finansial '.$action,null,['authorization_id'=>$id],$u))
            throw new OrderException('Audit finansial gagal.',503);
    }
    private function project(object $r): array
    {
        $out=(array)$r;unset($out['request_hash'],$out['request_key']);
        return $out+['financial_posting'=>in_array($r->kind,['supplier_invoice','supplier_invoice_partial','supplier_payment','inventory_opening','receivable_opening','receivable_collection','entity_opening','ap_bank_match','ar_bank_match','bank_match_reverse','pos_credit_issue','pos_credit_collection','pos_credit_reverse','pos_credit_void','historical_tender','supplier_expense_credit','supplier_expense_reverse','supplier_expense_debit','supplier_expense_debit_rev','provider_payout','provider_payout_rev'],true)&&$r->state==='approved','settlement_verified'=>false];
    }

    public function listing(User $u,?int $before): array
    {
        if(!self::canRead($u))throw new OrderException('Akses finansial ditolak.',403);
        $rows=DB::table('finance_authorizations')->where('store_id',$u->store_id)
            ->when($before!==null,fn($q)=>$q->where('id','<',$before))->orderByDesc('id')->limit(51)->get();
        $more=$rows->count()>50;$rows=$rows->take(50);
        return ['data'=>$rows->map(fn($r)=>$this->project($r))->values()->all(),'next_before'=>$more?(int)$rows->last()->id:null,
            'can_draft'=>self::canDraft($u),'can_approve'=>self::canDraft($u)&&$u->hasRole('owner'),'actor_id'=>(int)$u->id,
            'standard_cost_enabled'=>$this->flag('standard_cost'),'supplier_credit_enabled'=>$this->flag('supplier_credit'),'supplier_payable_enabled'=>$this->flag('supplier_invoice'),
            'inventory_gl_enabled'=>$this->flag('inventory_opening'),'invoice_debit_adjustment_enabled'=>$this->flag('supplier_expense_debit'),'invoice_expense_credit_enabled'=>$this->flag('supplier_expense_credit'),'partial_credit_enabled'=>(bool)config('mobile_checkout.partial_credit_enabled'),'partial_invoice_enabled'=>$this->flag('supplier_invoice_partial'),'line_matching_enabled'=>(bool)config('mobile_checkout.invoice_line_matching_enabled'),'supplier_payment_enabled'=>$this->flag('supplier_payment'),
            'provider_payout_enabled'=>$this->flag('provider_payout'),'midtrans_status_enabled'=>MidtransStatusEvidence::available($u),'midtrans_environment'=>(string)config('mobile_checkout.midtrans_environment'),
            'provider_evidence'=>app(MidtransStatusEvidence::class)->listing($u),'warehouse_historical_transactions_enabled'=>$this->flag('warehouse_history_v2'),'warehouse_historical_sales_enabled'=>$this->flag('warehouse_history_open'),'historical_tender_enabled'=>$this->flag('historical_tender'),'pos_credit_noncash_enabled'=>(bool)config('mobile_checkout.pos_credit_noncash_enabled'),'pos_credit_cash_enabled'=>(bool)config('mobile_checkout.pos_credit_cash_enabled'),'pos_credit_enabled'=>$this->flag('pos_credit_issue'),'receivable_gl_enabled'=>$this->flag('receivable_opening'),'receivable'=>app(ReceivableGl::class)->listing($u),
            'entity_gl_enabled'=>$this->flag('entity_opening'),'bank_document_matching_enabled'=>$this->flag('ap_bank_match'),'entity'=>app(EntityLedger::class)->listing($u),'store_id'=>(int)$u->store_id,
            'payable'=>app(ProcurementAccounts::class)->listing($u)];
    }
}
