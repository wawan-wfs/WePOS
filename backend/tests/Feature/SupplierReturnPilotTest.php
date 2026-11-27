<?php

namespace Tests\Feature;

use App\Models\{Product,Supplier,User,Warehouse};
use App\Services\{MobileTokens,PurchaseDraftService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

final class SupplierReturnPilotTest extends TestCase
{
    use PosFixtures,RefreshDatabase;
    private const EPOCH='f0cc6a44-1273-4ae3-8caa-d92ac815b20a';

    protected function setUp(): void
    {
        parent::setUp();$this->bootPos();
        $this->manager->givePermissionTo('approve_supplier_returns');
        config(['mobile_checkout.enabled'=>true,'mobile_checkout.operations_enabled'=>true,
            'mobile_checkout.epoch'=>self::EPOCH,'mobile_checkout.partial_receipt_enabled'=>true,
            'mobile_checkout.supplier_return_enabled'=>true,'mobile_checkout.warehouse_stock_enabled'=>true]);
    }

    private function api(User $user,string $method,string $path,array $data=[])
    {
        $this->app['auth']->forgetGuards();$this->app['auth']->shouldUse('web');
        return $this->json($method,'/api/v1/operations/'.$path,$data+['epoch'=>self::EPOCH,'request_key'=>(string)Str::uuid()],
            ['Authorization'=>'Bearer '.app(MobileTokens::class)->issue($user)]);
    }

    private function fixture(bool $tracked=false): array
    {
        $p=Product::create(['store_id'=>$this->store->id,'name'=>'Supplier return fixture','price'=>10000,
            'stock_quantity'=>0,'track_stock'=>true,'is_active'=>true]);
        $w=null;
        if($tracked){
            $w=new Warehouse(['name'=>'Return warehouse','code'=>'RETURN-A','is_active'=>true]);
            $w->store_id=$this->store->id;$w->is_default=false;$w->save();
            $this->api($this->owner,'POST','warehouse/'.$p->id.'/activate',
                ['warehouse_id'=>$w->id,'confirm_empty_product'=>true])->assertOk();
        }
        $s=Supplier::create(['store_id'=>$this->store->id,'name'=>'Return supplier','status'=>'active']);
        $po=app(PurchaseDraftService::class)->create($this->owner,['supplier_id'=>$s->id,
            'expected_date'=>today()->addDays(10)->toDateString(),'items'=>[['product_id'=>$p->id,'quantity'=>10,'unit_price'=>'100.00']]]);
        $item=$po->items()->firstOrFail();
        $r=$this->api($this->owner,'POST','purchases/'.$po->id.'/partial-receive',['confirm_received'=>true,
            'items'=>[['item_id'=>$item->id,'quantity'=>6,'expected_received'=>0]]])->assertOk();
        return [$p,$po,$item,(int)$r->json('batch_id'),$w];
    }

    private function requestData($item,int $qty=2,int $returned=0): array
    {
        return ['reason'=>'Damaged stock','items'=>[['item_id'=>$item->id,'quantity'=>$qty,'expected_returned'=>$returned]]];
    }

    public function test_return_approval_is_distinct_replay_safe_and_not_settlement(): void
    {
        [$p,$po,$item,$batch]=$this->fixture();
        $path='supplier-returns/receipt/'.$batch;
        $data=$this->requestData($item)+['request_key'=>(string)Str::uuid()];
        $r=$this->api($this->owner,'POST',$path,$data)->assertOk()->assertJsonPath('reference_value','200.00');
        $id=$r->json('return_id');
        $this->api($this->owner,'POST',$path,$data)->assertOk()->assertJsonPath('receipt.replayed',true);
        $this->assertEquals(6,$p->fresh()->stock_quantity);
        $approve='supplier-returns/'.$id.'/approve';
        $this->api($this->owner,'POST',$approve,['confirm_dispatched'=>true])->assertConflict();
        $key=['confirm_dispatched'=>true,'request_key'=>(string)Str::uuid()];
        $this->api($this->manager,'POST',$approve,$key)->assertOk()->assertJsonPath('settlement_recorded',false);
        $this->api($this->manager,'POST',$approve,$key)->assertOk()->assertJsonPath('receipt.replayed',true);
        $this->assertEquals(4,$p->fresh()->stock_quantity);
        $this->assertEquals(6,$item->fresh()->received_quantity);
        $this->assertSame('partial',$po->fresh()->status);
        $this->assertDatabaseHas('stock_ledgers',['reference_type'=>'supplier_return_batch','reference_id'=>$id,'quantity'=>-2,'type'=>'out']);
        $this->assertDatabaseCount('supplier_return_batches',1);
        $this->api($this->owner,'GET',$path)->assertOk()->assertJsonPath('lines.0.returned',2);
    }

    public function test_credit_document_register_does_not_mutate_stock_or_post_settlement(): void
    {
        [$p,$po,$item,$batch]=$this->fixture();
        $return=$this->api($this->owner,'POST','supplier-returns/receipt/'.$batch,$this->requestData($item))->assertOk()->json('return_id');
        $this->api($this->manager,'POST','supplier-returns/'.$return.'/approve',['confirm_dispatched'=>true])->assertOk();
        $this->manager->givePermissionTo(['view_finance','manage_expenses']);
        config(['mobile_checkout.supplier_credit_enabled'=>true]);
        $path='/operations/finance-evidence';
        $data=['request_key'=>(string)Str::uuid(),'kind'=>'supplier_credit','subject_id'=>$return,'variant_key'=>0,
            'amount'=>'201.00','document_ref'=>'CN-1','document_sha256'=>str_repeat('b',64),'reason'=>'Supplier credit document'];
        $this->actingAs($this->manager)->postJson($path,$data)->assertConflict();
        $data['amount']='150.00';
        $id=$this->actingAs($this->manager)->postJson($path,$data)->assertOk()->json('id');
        $this->actingAs($this->manager)->postJson($path,$data)->assertOk()->assertJsonPath('id',$id);
        $this->actingAs($this->owner)->postJson($path.'/'.$id.'/decision',['decision'=>'approve','reason'=>'Reviewed document'])
            ->assertOk()->assertJsonPath('financial_posting',false)->assertJsonPath('settlement_verified',false);
        $this->actingAs($this->manager)->postJson($path,array_replace($data,['request_key'=>(string)Str::uuid()]))->assertConflict();
        $this->assertEquals(4,$p->fresh()->stock_quantity);
        $this->assertDatabaseCount('accounting_entries',0);
    }

    public function test_matched_invoice_credit_and_original_reversal(): void
    {
        [$p,$po,$item,$batch]=$this->fixture();
        $this->manager->givePermissionTo(['view_finance','manage_expenses']);
        config(['mobile_checkout.supplier_payable_enabled'=>true,'mobile_checkout.supplier_credit_enabled'=>true]);
        $path='/operations/finance-evidence';
        $doc=['request_key'=>(string)Str::uuid(),'kind'=>'supplier_invoice','subject_id'=>$batch,'variant_key'=>0,
            'amount'=>'599.00','document_ref'=>'INV-MATCH','document_sha256'=>str_repeat('a',64),'reason'=>'Match original invoice'];
        $this->actingAs($this->manager)->postJson($path,$doc)->assertConflict();
        $doc['amount']='600.00';
        $invoice=$this->actingAs($this->manager)->postJson($path,$doc)->assertOk()->json('id');
        $this->actingAs($this->owner)->postJson($path.'/'.$invoice.'/decision',['decision'=>'approve','reason'=>'Reviewed invoice'])->assertOk();
        $this->assertDatabaseHas('supplier_payable_entries',['authorization_id'=>$invoice,'kind'=>'invoice','amount_minor'=>60000]);
        $ret=$this->api($this->owner,'POST','supplier-returns/receipt/'.$batch,$this->requestData($item))->assertOk()->json('return_id');
        $this->api($this->manager,'POST','supplier-returns/'.$ret.'/approve',['confirm_dispatched'=>true])->assertOk();
        $credit=['request_key'=>(string)Str::uuid(),'kind'=>'supplier_credit','subject_id'=>$ret,'variant_key'=>0,
            'amount'=>'200.00','document_ref'=>'CN-MATCH','document_sha256'=>str_repeat('b',64),'reason'=>'Original credit'];
        $cid=$this->actingAs($this->manager)->postJson($path,$credit)->assertOk()->json('id');
        $this->actingAs($this->owner)->postJson($path.'/'.$cid.'/decision',['decision'=>'approve','reason'=>'Reviewed credit'])->assertOk();
        $apply=['action'=>'apply','reason'=>'Apply matched invoice','confirm'=>true];
        $entry=$this->actingAs($this->owner)->postJson($path.'/'.$cid.'/credit',$apply)->assertOk()->json('id');
        $this->actingAs($this->owner)->postJson($path.'/'.$cid.'/credit',$apply)->assertOk()->assertJsonPath('replayed',true);
        config(['mobile_checkout.supplier_payable_enabled'=>false]);
        $this->actingAs($this->owner)->postJson($path.'/'.$cid.'/credit',['action'=>'reverse','reason'=>'Original reversal','confirm'=>true])
            ->assertOk()->assertJsonPath('reverses_id',$entry);
        $this->assertDatabaseCount('supplier_payable_entries',3);
        $this->assertEquals(4,$p->fresh()->stock_quantity);
        $this->assertDatabaseCount('accounting_entries',0);
    }

    public function test_actual_cost_fifo_snapshot_and_refund(): void
    {
        [$p,$po,$item,$batch]=$this->fixture();
        $this->actingAs($this->owner)->getJson('/products/'.$p->id.'/actual-cost-preview?method=fifo')->assertOk()->assertJsonPath('stock',6)->assertJsonPath('value_minor',60000)->assertJsonPath('preview_only',true);
        config(['mobile_checkout.actual_cost_enabled'=>true,'mobile_checkout.actual_cost_method'=>'fifo']);
        $this->openShift($this->cashier);
        $id=$this->sale($this->cashier,[$this->line($p,2)]);
        $this->assertDatabaseHas('actual_cost_snapshots',['order_id'=>$id,'kind'=>'sale','method'=>'fifo','quantity'=>2,'cost_minor'=>20000]);
        config(['mobile_checkout.actual_cost_enabled'=>false]);
        $this->actingAs($this->owner)->postJson('/pos/orders/'.$id.'/refund',['reason'=>'Refund original'])->assertOk();
        $this->assertDatabaseHas('actual_cost_snapshots',['order_id'=>$id,'kind'=>'reversal','quantity'=>2,'cost_minor'=>20000]);
    }

    public function test_line_invoice_payment_and_credit_share_outstanding_limit(): void
    {
        [$p,$po,$item,$batch]=$this->fixture();
        $this->manager->givePermissionTo(['view_finance','manage_expenses']);
        config(['mobile_checkout.supplier_payable_enabled'=>true,'mobile_checkout.supplier_payment_enabled'=>true,
            'mobile_checkout.invoice_line_matching_enabled'=>true,'mobile_checkout.supplier_credit_enabled'=>true]);
        $path='/operations/finance-evidence';
        $receipt=$this->actingAs($this->manager)->getJson($path.'/receipt/'.$batch)->assertOk()->json();
        $line=array_values($receipt['lines'])[0];
        $doc=['request_key'=>(string)Str::uuid(),'kind'=>'supplier_invoice','subject_id'=>$batch,'variant_key'=>0,
            'amount'=>'600.00','document_ref'=>'INV-LINE','document_sha256'=>str_repeat('c',64),'reason'=>'Matched physical invoice'];
        $this->actingAs($this->manager)->postJson($path,$doc)->assertConflict();
        $doc['invoice_lines']=[['ledger_id'=>$line['ledger_id'],'quantity'=>3,'unit_minor'=>20000]];
        $this->actingAs($this->manager)->postJson($path,$doc)->assertConflict();
        $doc['invoice_lines']=[['ledger_id'=>$line['ledger_id'],'quantity'=>6,'unit_minor'=>10000]];
        $invoice=$this->actingAs($this->manager)->postJson($path,$doc)->assertOk()->json('id');
        $this->actingAs($this->owner)->postJson($path.'/'.$invoice.'/decision',['decision'=>'approve','reason'=>'Matched each invoice line'])->assertOk();
        $payment=['request_key'=>(string)Str::uuid(),'kind'=>'supplier_payment','subject_id'=>$invoice,'variant_key'=>0,
            'amount'=>'500.00','document_ref'=>'PAY-LINE','document_sha256'=>str_repeat('d',64),'reason'=>'Evidence of external payment'];
        $pid=$this->actingAs($this->manager)->postJson($path,$payment)->assertOk()->json('id');
        $this->actingAs($this->manager)->postJson($path.'/'.$pid.'/decision',['decision'=>'approve','reason'=>'Self approval denied'])->assertForbidden();
        $this->actingAs($this->owner)->postJson($path.'/'.$pid.'/decision',['decision'=>'approve','reason'=>'Reviewed payment'])->assertOk()->assertJsonPath('settlement_verified',false);
        $this->assertDatabaseHas('supplier_payable_entries',['authorization_id'=>$pid,'kind'=>'payment','amount_minor'=>50000]);
        $this->actingAs($this->manager)->postJson($path,array_replace($payment,['request_key'=>(string)Str::uuid(),'document_ref'=>'PAY-OVER','document_sha256'=>str_repeat('e',64),'amount'=>'101.00']))->assertConflict();
        $ret=$this->api($this->owner,'POST','supplier-returns/receipt/'.$batch,$this->requestData($item))->assertOk()->json('return_id');
        $this->api($this->manager,'POST','supplier-returns/'.$ret.'/approve',['confirm_dispatched'=>true])->assertOk();
        $credit=['request_key'=>(string)Str::uuid(),'kind'=>'supplier_credit','subject_id'=>$ret,'variant_key'=>0,
            'amount'=>'200.00','document_ref'=>'CN-LINE','document_sha256'=>str_repeat('f',64),'reason'=>'Original credit'];
        $cid=$this->actingAs($this->manager)->postJson($path,$credit)->assertOk()->json('id');
        $this->actingAs($this->owner)->postJson($path.'/'.$cid.'/decision',['decision'=>'approve','reason'=>'Reviewed credit'])->assertOk();
        $apply=['action'=>'apply','reason'=>'Apply to invoice','confirm'=>true];
        $this->actingAs($this->owner)->postJson($path.'/'.$cid.'/credit',$apply)->assertConflict();
        config(['mobile_checkout.supplier_payment_enabled'=>false]);
        $rev=['reason'=>'Original payment reversed','confirm'=>true];
        $this->actingAs($this->owner)->postJson($path.'/'.$pid.'/payment-reversal',$rev)->assertOk();
        $this->actingAs($this->owner)->postJson($path.'/'.$pid.'/payment-reversal',$rev)->assertOk()->assertJsonPath('replayed',true);
        $this->actingAs($this->owner)->postJson($path.'/'.$cid.'/credit',$apply)->assertOk();
        $this->assertDatabaseCount('supplier_payable_entries',4);
    }

    public function test_inventory_opening_and_actual_cogs_post_and_reverse(): void
    {
        [$p,$po,$item,$batch]=$this->fixture();
        $this->manager->givePermissionTo(['view_finance','manage_expenses']);
        config(['mobile_checkout.inventory_gl_enabled'=>true,'mobile_checkout.actual_cost_enabled'=>true,'mobile_checkout.actual_cost_method'=>'fifo']);
        $path='/operations/finance-evidence';
        $preview=$this->actingAs($this->owner)->getJson('/products/'.$p->id.'/actual-cost-preview?method=fifo')->assertOk()->json();
        $doc=['request_key'=>(string)Str::uuid(),'kind'=>'inventory_opening','subject_id'=>$p->id,'variant_key'=>0,
            'amount'=>'600.00','document_ref'=>'OPEN-FIFO','document_sha256'=>str_repeat('a',64),'reason'=>'Verified opening',
            'valuation_method'=>'fifo','source_digest'=>$preview['history_digest']];
        $id=$this->actingAs($this->manager)->postJson($path,$doc)->assertOk()->json('id');
        $this->actingAs($this->owner)->postJson($path.'/'.$id.'/decision',['decision'=>'approve','reason'=>'Verified opening'])->assertOk();
        $this->assertDatabaseHas('inventory_gl_entries',['kind'=>'opening','amount_minor'=>60000,'stock_after'=>6,'value_after'=>60000]);
        $this->openShift($this->cashier);$sale=$this->sale($this->cashier,[$this->line($p,2)]);
        $this->assertDatabaseHas('inventory_gl_entries',['kind'=>'sale','amount_minor'=>20000,'stock_after'=>4,'value_after'=>40000]);
        config(['mobile_checkout.inventory_gl_enabled'=>false,'mobile_checkout.actual_cost_enabled'=>false]);
        $this->actingAs($this->owner)->postJson('/pos/orders/'.$sale.'/refund',['reason'=>'Original refund'])->assertOk();
        $this->assertDatabaseHas('inventory_gl_entries',['kind'=>'refund','amount_minor'=>20000,'stock_after'=>6,'value_after'=>60000]);
        $report=$this->actingAs($this->owner)->getJson('/operations/general-ledger/report')->assertOk()->json();
        $this->assertSame($report['debit'],$report['credit']);$this->assertFalse($report['full_general_ledger']);
        $inventory=collect($report['accounts'])->firstWhere('account','inventory');
        $this->assertEquals(60000,$inventory['debit']-$inventory['credit']);
    }

    public function test_external_ar_collection_and_reversal_does_not_create_sale(): void
    {
        $customer=\App\Models\Customer::create(['store_id'=>$this->store->id,'name'=>'External opening fixture']);
        $this->manager->givePermissionTo(['view_finance','manage_expenses']);
        config(['mobile_checkout.receivable_gl_enabled'=>true]);$path='/operations/finance-evidence';
        $doc=['request_key'=>(string)Str::uuid(),'kind'=>'receivable_opening','subject_id'=>$customer->id,'variant_key'=>0,
            'amount'=>'400.00','document_ref'=>'AR-OPEN','document_sha256'=>str_repeat('a',64),'reason'=>'External opening'];
        $id=$this->actingAs($this->manager)->postJson($path,$doc)->assertOk()->json('id');
        $this->actingAs($this->owner)->postJson($path.'/'.$id.'/decision',['decision'=>'approve','reason'=>'Reviewed opening'])->assertOk();
        $collection=['request_key'=>(string)Str::uuid(),'kind'=>'receivable_collection','subject_id'=>$id,'variant_key'=>0,
            'amount'=>'300.00','document_ref'=>'AR-COL','document_sha256'=>str_repeat('b',64),'reason'=>'External receipt'];
        $cid=$this->actingAs($this->manager)->postJson($path,$collection)->assertOk()->json('id');
        $this->actingAs($this->owner)->postJson($path.'/'.$cid.'/decision',['decision'=>'approve','reason'=>'Reviewed receipt'])->assertOk();
        $this->actingAs($this->manager)->postJson($path,array_replace($collection,['request_key'=>(string)Str::uuid(),'amount'=>'101.00','document_ref'=>'AR-OVER','document_sha256'=>str_repeat('c',64)]))->assertConflict();
        config(['mobile_checkout.receivable_gl_enabled'=>false]);
        $this->actingAs($this->owner)->postJson($path.'/'.$cid.'/collection-reversal',['reason'=>'External correction','confirm'=>true])->assertOk();
        $this->assertDatabaseCount('receivable_gl_entries',3);
        $this->assertDatabaseHas('receivable_gl_entries',['kind'=>'collection_reverse','amount_minor'=>30000]);
        $this->assertDatabaseCount('accounting_entries',0);
    }

    public function test_partial_invoice_reservations_and_document_matched_bank_reversal(): void
    {
        [$p,$po,$item,$batch]=$this->fixture();
        $this->manager->givePermissionTo(['view_finance','manage_expenses']);
        config(['mobile_checkout.entity_gl_enabled'=>true,'mobile_checkout.accounting_journal_enabled'=>true,
            'mobile_checkout.bank_document_matching_enabled'=>true,'mobile_checkout.supplier_payable_enabled'=>true,
            'mobile_checkout.partial_invoice_enabled'=>true,'mobile_checkout.supplier_payment_enabled'=>true]);
        $path='/operations/finance-evidence';
        $draft=function(array $data)use($path){return $this->actingAs($this->manager)->postJson($path,$data+[
            'request_key'=>(string)Str::uuid(),'variant_key'=>0,'reason'=>'Review original evidence']);};
        $approve=function(int $id)use($path){return $this->actingAs($this->owner)->postJson($path.'/'.$id.'/decision',['decision'=>'approve','reason'=>'Reviewed independently']);};
        $opening=$draft(['kind'=>'entity_opening','subject_id'=>$this->store->id,'amount'=>'1000.00','document_ref'=>'ENTITY-OPEN',
            'document_sha256'=>str_repeat('a',64),'opening_lines'=>[['account'=>'bank','debit'=>100000,'credit'=>0],['account'=>'capital','debit'=>0,'credit'=>100000]]])->assertOk()->json('id');
        $approve($opening)->assertOk();
        $receipt=$this->actingAs($this->manager)->getJson($path.'/receipt/'.$batch)->assertOk()->json();
        $line=array_values($receipt['lines'])[0];
        $doc=['kind'=>'supplier_invoice_partial','subject_id'=>$batch,'amount'=>'330.00','document_ref'=>'PARTIAL-ONE','document_sha256'=>str_repeat('b',64),
            'invoice_lines'=>[['ledger_id'=>$line['ledger_id'],'quantity'=>3,'unit_minor'=>10000]],'tax_minor'=>1000,'freight_minor'=>2000];
        $id=$draft($doc)->assertOk()->json('id');
        $draft(array_replace($doc,['document_ref'=>'OVER','document_sha256'=>str_repeat('c',64),'amount'=>'400.00','tax_minor'=>0,'freight_minor'=>0,
            'invoice_lines'=>[['ledger_id'=>$line['ledger_id'],'quantity'=>4,'unit_minor'=>10000]]]))->assertConflict();
        $approve($id)->assertOk();
        $id2=$draft(array_replace($doc,['document_ref'=>'PARTIAL-TWO','document_sha256'=>str_repeat('d',64),'amount'=>'300.00','tax_minor'=>0,'freight_minor'=>0]))->assertOk()->json('id');
        $approve($id2)->assertOk();
        $pay=$draft(['kind'=>'supplier_payment','subject_id'=>$id,'amount'=>'330.00','document_ref'=>'PARTIAL-PAY','document_sha256'=>str_repeat('e',64)])->assertOk()->json('id');
        $approve($pay)->assertOk();
        $entry=DB::table('supplier_payable_entries')->where('authorization_id',$pay)->where('kind','payment')->first();
        $match=$draft(['kind'=>'ap_bank_match','subject_id'=>$entry->id,'amount'=>'330.00','document_ref'=>'BANK-LINE-001','document_sha256'=>str_repeat('f',64)])->assertOk()->json('id');
        $approve($match)->assertOk()->assertJsonPath('settlement_verified',false);
        $this->actingAs($this->owner)->postJson($path.'/'.$pay.'/payment-reversal',['reason'=>'Attempt before match reversal','confirm'=>true])->assertConflict();
        $bank=DB::table('entity_gl_entries')->where('authorization_id',$match)->first();
        config(['mobile_checkout.bank_document_matching_enabled'=>false]);
        $reverse=$draft(['kind'=>'bank_match_reverse','subject_id'=>$bank->id,'amount'=>'330.00','document_ref'=>'BANK-REV-001','document_sha256'=>str_repeat('1',64)])->assertOk()->json('id');
        $approve($reverse)->assertOk();
        $this->actingAs($this->owner)->postJson($path.'/'.$pay.'/payment-reversal',['reason'=>'Corrected original payment','confirm'=>true])->assertOk();
        $this->assertDatabaseCount('entity_gl_entries',3);
        $report=$this->actingAs($this->owner)->getJson('/operations/general-ledger/report')->assertOk()->json();
        $this->assertSame($report['debit'],$report['credit']);
    }

    public function test_receivable_aging_preserves_unknown_due_dates(): void
    {
        $this->manager->givePermissionTo(['view_finance','manage_expenses']);
        config(['mobile_checkout.receivable_gl_enabled'=>true]);$path='/operations/finance-evidence';
        $c=\App\Models\Customer::create(['store_id'=>$this->store->id,'name'=>'Aging fixture']);
        $id=$this->actingAs($this->manager)->postJson($path,['request_key'=>(string)Str::uuid(),'kind'=>'receivable_opening','subject_id'=>$c->id,
            'variant_key'=>0,'amount'=>'100.00','document_ref'=>'AGING-1','document_sha256'=>str_repeat('a',64),'reason'=>'External opening',
            'due_date'=>now()->subDays(31)->toDateString()])->assertOk()->json('id');
        $this->actingAs($this->owner)->postJson($path.'/'.$id.'/decision',['decision'=>'approve','reason'=>'Reviewed opening'])->assertOk();
        $this->actingAs($this->owner)->getJson('/operations/general-ledger/aging')->assertOk()->assertJsonPath('buckets.31_60',10000)->assertJsonPath('total_minor',10000);
    }

    public function test_competing_draft_and_overreturn_rejected_without_double_stock(): void
    {
        [$p,$po,$item,$batch]=$this->fixture(true);
        $path='supplier-returns/receipt/'.$batch;
        $a=$this->api($this->owner,'POST',$path,$this->requestData($item,4))->assertOk()->json('return_id');
        $b=$this->api($this->owner,'POST',$path,$this->requestData($item,3))->assertOk()->json('return_id');
        $this->api($this->manager,'POST','supplier-returns/'.$a.'/approve',['confirm_dispatched'=>true])->assertOk();
        $this->api($this->manager,'POST','supplier-returns/'.$b.'/approve',['confirm_dispatched'=>true])->assertConflict();
        $this->api($this->owner,'POST',$path,$this->requestData($item,3,4))->assertConflict();
        $this->assertEquals(2,$p->fresh()->stock_quantity);
        $this->assertDatabaseHas('warehouse_stock_balances',['product_id'=>$p->id,'quantity'=>2]);
        $this->assertDatabaseHas('supplier_return_batches',['id'=>$b,'state'=>'pending']);
    }

    public function test_routed_receipt_returns_to_original_nondefault_location(): void
    {
        $p=Product::create(['store_id'=>$this->store->id,'name'=>'Routed fixture','price'=>10000,'stock_quantity'=>0,'track_stock'=>true,'is_active'=>true]);
        $a=new Warehouse(['name'=>'Default','code'=>'RET-DEF','is_active'=>true]);$a->store_id=$this->store->id;$a->is_default=false;$a->save();
        $b=new Warehouse(['name'=>'Destination','code'=>'RET-DEST','is_active'=>true]);$b->store_id=$this->store->id;$b->is_default=false;$b->save();
        $this->api($this->owner,'POST','warehouse/'.$p->id.'/activate',['warehouse_id'=>$a->id,'confirm_empty_product'=>true])->assertOk();
        $s=Supplier::create(['store_id'=>$this->store->id,'name'=>'Routed supplier','status'=>'active']);
        $po=app(PurchaseDraftService::class)->create($this->owner,['supplier_id'=>$s->id,'expected_date'=>today()->addDays(10)->toDateString(),
            'items'=>[['product_id'=>$p->id,'quantity'=>5,'unit_price'=>'100.00']]]);
        $item=$po->items()->firstOrFail();
        $path='purchases/'.$po->id.'/partial-receive';
        $data=['warehouse_id'=>$b->id,'confirm_received'=>true,'items'=>[['item_id'=>$item->id,'quantity'=>5,'expected_received'=>0]]];
        $this->api($this->owner,'POST',$path,$data)->assertConflict();
        config(['mobile_checkout.warehouse_receipt_routing_enabled'=>true]);
        $batch=$this->api($this->owner,'POST',$path,$data)->assertOk()->assertJsonPath('lines.0.warehouse_id',$b->id)->json('batch_id');
        $ret=$this->api($this->owner,'POST','supplier-returns/receipt/'.$batch,$this->requestData($item))->assertOk()->json('return_id');
        config(['mobile_checkout.warehouse_receipt_routing_enabled'=>false]);
        $this->api($this->manager,'POST','supplier-returns/'.$ret.'/approve',['confirm_dispatched'=>true])->assertOk()->assertJsonPath('lines.0.warehouse_id',$b->id);
        $this->assertDatabaseHas('warehouse_stock_balances',['product_id'=>$p->id,'warehouse_id'=>$b->id,'quantity'=>3]);
        $this->assertEquals(3,$p->fresh()->stock_quantity);
    }

    public function test_decision_permissions_and_cancellation_do_not_move_stock(): void
    {
        [$p,$po,$item,$batch]=$this->fixture();
        $path='supplier-returns/receipt/'.$batch;
        $id=$this->api($this->owner,'POST',$path,$this->requestData($item))->assertOk()->json('return_id');
        $this->manager->revokePermissionTo('approve_supplier_returns');
        $this->api($this->manager,'POST','supplier-returns/'.$id.'/approve',['confirm_dispatched'=>true])->assertForbidden();
        $this->api($this->manager,'POST','supplier-returns/'.$id.'/decision',['decision'=>'cancel','reason'=>'Other operator'])->assertConflict();
        $this->api($this->owner,'POST','supplier-returns/'.$id.'/decision',['decision'=>'cancel','reason'=>'Count corrected'])->assertOk()->assertJsonPath('state','cancelled');
        $this->assertEquals(6,$p->fresh()->stock_quantity);
        $this->api($this->owner,'GET','supplier-returns/'.$id)->assertOk()->assertJsonPath('state','cancelled');
        $this->api($this->owner,'GET','supplier-returns?kind=receipts')->assertOk();
    }

    public function test_disabled_and_unauthorized_actor_cannot_create_return(): void
    {
        [$p,$po,$item,$batch]=$this->fixture();
        $path='supplier-returns/receipt/'.$batch;
        config(['mobile_checkout.supplier_return_enabled'=>false]);
        $this->api($this->owner,'POST',$path,$this->requestData($item))->assertConflict();
        config(['mobile_checkout.supplier_return_enabled'=>true]);
        $this->api($this->cashier,'POST',$path,$this->requestData($item))->assertForbidden();
        $this->assertDatabaseCount('supplier_return_batches',0);
        $this->assertEquals(6,$p->fresh()->stock_quantity);
    }
}
