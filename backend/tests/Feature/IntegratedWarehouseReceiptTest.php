<?php

namespace Tests\Feature;

use App\Models\{Product,StockLedger,Store,Supplier,Warehouse};
use App\Services\{MobileTokens,OrderException,PurchaseDraftService,WarehouseStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

final class IntegratedWarehouseReceiptTest extends TestCase
{
    use PosFixtures,RefreshDatabase;
    private const EPOCH='f0cc6a44-1273-4ae3-8caa-d92ac815b20a';

    protected function setUp(): void
    {
        parent::setUp();$this->bootPos();
        config(['mobile_checkout.enabled'=>true,'mobile_checkout.operations_enabled'=>true,
            'mobile_checkout.epoch'=>self::EPOCH,'mobile_checkout.partial_receipt_enabled'=>true,
            'mobile_checkout.warehouse_stock_enabled'=>true]);
    }
    private function api(string $method,string $path,array $data=[])
    {
        $this->app['auth']->forgetGuards();$this->app['auth']->shouldUse('web');
        return $this->json($method,'/api/v1/operations/'.$path,$data+['epoch'=>self::EPOCH,'request_key'=>(string)Str::uuid()],
            ['Authorization'=>'Bearer '.app(MobileTokens::class)->issue($this->owner)]);
    }
    private function productFixture(): Product
    {
        return Product::create(['store_id'=>$this->store->id,'name'=>'Warehouse integrated fixture','price'=>10000,
            'stock_quantity'=>0,'track_stock'=>true,'is_active'=>true]);
    }
    private function location(string $code): Warehouse
    {
        $w=new Warehouse(['name'=>'Fixture '.$code,'code'=>$code,'is_active'=>true]);
        $w->store_id=$this->store->id;$w->is_default=false;$w->save();return $w;
    }
    private function purchase(Product $p)
    {
        $supplier=Supplier::create(['store_id'=>$this->store->id,'name'=>'Warehouse supplier','status'=>'active']);
        return app(PurchaseDraftService::class)->create($this->owner,['supplier_id'=>$supplier->id,
            'expected_date'=>today()->addDays(10)->toDateString(),'items'=>[['product_id'=>$p->id,'quantity'=>10,'unit_price'=>'100.00']]]);
    }
    public function test_partial_receipts_bind_revisions_and_terminal_evidence(): void
    {
        $p=$this->productFixture();$po=$this->purchase($p);$line=$po->items()->firstOrFail();
        $path='purchases/'.$po->id.'/partial-receive';
        $payload=['request_key'=>(string)Str::uuid(),'confirm_received'=>true,'items'=>[
            ['item_id'=>$line->id,'quantity'=>4,'expected_received'=>0]]];
        $this->api('POST',$path,$payload)->assertOk()->assertJsonPath('remaining_units',6);
        $this->api('POST',$path,$payload)->assertOk()->assertJsonPath('receipt.replayed',true);
        $this->api('POST',$path,array_replace($payload,['request_key'=>(string)Str::uuid()]))->assertConflict();
        $this->assertSame('partial',$po->fresh()->status);
        $this->assertEquals(4,$p->fresh()->stock_quantity);
        $this->assertDatabaseCount('purchase_receipt_batches',1);
        try{$po->markReceived($this->owner->id);$this->fail('Legacy full receipt must not bypass batch evidence');}
        catch(OrderException $e){$this->assertSame(409,$e->status);}
        $this->api('POST',$path,['confirm_received'=>true,'items'=>[['item_id'=>$line->id,'quantity'=>6,'expected_received'=>4]]])
            ->assertOk()->assertJsonPath('remaining_units',0)->assertJsonPath('status','received');
        $this->assertEquals(10,$p->fresh()->stock_quantity);
        $this->assertDatabaseCount('purchase_receipt_batches',2);
    }
    public function test_location_transfer_conserves_aggregate_and_default_sale_capacity(): void
    {
        $p=$this->productFixture();$a=$this->location('LOC-A');$b=$this->location('LOC-B');
        $this->api('POST','warehouse/'.$p->id.'/activate',['warehouse_id'=>$a->id,'confirm_empty_product'=>true])->assertOk();
        $po=$this->purchase($p);$line=$po->items()->firstOrFail();
        $this->api('POST','purchases/'.$po->id.'/partial-receive',['confirm_received'=>true,
            'items'=>[['item_id'=>$line->id,'quantity'=>10,'expected_received'=>0]]])->assertOk();
        $path='warehouse/'.$p->id.'/transfer';
        $data=['request_key'=>(string)Str::uuid(),'source_id'=>$a->id,'destination_id'=>$b->id,'quantity'=>6,
            'source_revision'=>1,'destination_revision'=>0,'reason'=>'Counted transfer','confirm_transfer'=>true];
        $this->api('POST',$path,$data)->assertOk()->assertJsonPath('aggregate',10);
        $this->api('POST',$path,$data)->assertOk()->assertJsonPath('receipt.replayed',true);
        $this->api('POST',$path,array_replace($data,['request_key'=>(string)Str::uuid()]))->assertConflict();
        $this->assertDatabaseHas('warehouse_stock_balances',['product_id'=>$p->id,'warehouse_id'=>$a->id,'quantity'=>4,'revision'=>2]);
        $this->assertDatabaseHas('warehouse_stock_balances',['product_id'=>$p->id,'warehouse_id'=>$b->id,'quantity'=>6,'revision'=>1]);
        $this->assertEquals(10,$p->fresh()->stock_quantity);
        $this->openShift($this->cashier);
        $this->createOrder($this->cashier,[$this->line($p,5)])->assertUnprocessable();
        $this->sale($this->cashier,[$this->line($p,2)]);
        $this->assertEquals(8,$p->fresh()->stock_quantity);
        $this->assertDatabaseHas('warehouse_stock_balances',['product_id'=>$p->id,'warehouse_id'=>$a->id,'quantity'=>2]);
    }
    public function test_explicit_sale_refund_and_retry_route(): void
    {
        $p=$this->productFixture();$a=$this->location('POS-A');$b=$this->location('POS-B');
        $this->api('POST','warehouse/'.$p->id.'/activate',['warehouse_id'=>$a->id,'confirm_empty_product'=>true])->assertOk();
        config(['mobile_checkout.warehouse_receipt_routing_enabled'=>true]);
        $po=$this->purchase($p);$line=$po->items()->firstOrFail();
        $this->api('POST','purchases/'.$po->id.'/partial-receive',['warehouse_id'=>$b->id,'confirm_received'=>true,
            'items'=>[['item_id'=>$line->id,'quantity'=>10,'expected_received'=>0]]])->assertOk();
        $this->openShift($this->cashier);
        $extra=['warehouse_id'=>$b->id,'idempotency_key'=>(string)Str::uuid()];
        $this->createOrder($this->cashier,[$this->line($p,3)],$extra)->assertConflict();
        config(['mobile_checkout.warehouse_sale_routing_enabled'=>true]);
        $created=$this->createOrder($this->cashier,[$this->line($p,3)],$extra)->assertOk()->assertJsonPath('order.warehouse_id',$b->id);
        $id=$created->json('order.id');
        $this->createOrder($this->cashier,[$this->line($p,3)],$extra)->assertOk()->assertJsonPath('order.id',$id);
        $this->createOrder($this->cashier,[$this->line($p,3)],array_replace($extra,['warehouse_id'=>$a->id]))->assertConflict();
        $this->payOrder($this->cashier,$id,[['payment_method'=>'cash','amount'=>(float)$created->json('order.total')]])->assertOk();
        $this->assertEquals(7,$p->fresh()->stock_quantity);
        $this->assertDatabaseHas('warehouse_stock_balances',['product_id'=>$p->id,'warehouse_id'=>$b->id,'quantity'=>7]);
        config(['mobile_checkout.warehouse_sale_routing_enabled'=>false,'mobile_checkout.warehouse_stock_enabled'=>false]);
        $this->actingAs($this->owner)->postJson('/pos/orders/'.$id.'/refund',['reason'=>'Return to original location'])->assertOk();
        $this->assertEquals(10,$p->fresh()->stock_quantity);
        $this->assertDatabaseHas('warehouse_stock_balances',['product_id'=>$p->id,'warehouse_id'=>$b->id,'quantity'=>10]);
        $this->assertDatabaseMissing('warehouse_stock_balances',['product_id'=>$p->id,'warehouse_id'=>$a->id]);
    }

    public function test_historical_opening_conserves_stock_and_rejects_stale_digest(): void
    {
        $p=$this->productFixture();$a=$this->location('OPEN-A');$b=$this->location('OPEN-B');
        $p->adjustStock(10,'in','Counted legacy stock',$this->owner->id);
        config(['mobile_checkout.warehouse_opening_enabled'=>true]);
        $path='warehouse/'.$p->id.'/opening';
        $preview=$this->api('GET',$path)->assertOk()->json();
        $d=['expected_stock'=>10,'history_digest'=>$preview['history_digest'],'default_warehouse_id'=>$a->id,
            'allocations'=>[['warehouse_id'=>$a->id,'quantity'=>4],['warehouse_id'=>$b->id,'quantity'=>6]],
            'reason'=>'Physical count','confirm_count'=>true,'request_key'=>(string)Str::uuid()];
        $this->api('POST',$path,array_replace($d,['history_digest'=>str_repeat('a',64)]))->assertConflict();
        $this->api('POST',$path,$d)->assertOk()->assertJsonPath('stock',10);
        $this->api('POST',$path,$d)->assertOk()->assertJsonPath('receipt.replayed',true);
        $this->assertEquals(10,$p->fresh()->stock_quantity);
        $this->assertDatabaseHas('warehouse_stock_balances',['product_id'=>$p->id,'warehouse_id'=>$a->id,'quantity'=>4]);
        $this->assertDatabaseHas('warehouse_stock_balances',['product_id'=>$p->id,'warehouse_id'=>$b->id,'quantity'=>6]);
        $this->assertDatabaseCount('warehouse_opening_evidence',1);
    }

    public function test_untracked_warehouse_reconciliation_does_not_invent_location(): void
    {
        $p=$this->productFixture();$p->adjustStock(10,'in','Historical count',$this->owner->id);
        $this->actingAs($this->owner)->getJson('/warehouse-reconciliation/'.$p->id)->assertOk()
            ->assertJsonPath('verified',false)->assertJsonPath('unlocated_ledger_count',1);
        $this->assertFalse((bool)$p->fresh()->warehouse_tracking);
    }

    public function test_historical_variant_opening_from_actual_opname(): void
    {
        $p=$this->productFixture();$a=$this->location('VOPEN-A');$b=$this->location('VOPEN-B');
        $v1=$p->variants()->create(['name'=>'A','price'=>'10000.00','stock_quantity'=>0,'is_active'=>true]);
        $v2=$p->variants()->create(['name'=>'B','price'=>'10000.00','stock_quantity'=>0,'is_active'=>true]);
        config(['mobile_checkout.variant_stock_enabled'=>true,'mobile_checkout.warehouse_opening_enabled'=>true]);
        $this->api('POST','stock/variant/'.$p->id.'/activate',['confirm_empty_product'=>true])->assertOk();
        foreach([[$v1,4],[$v2,6]] as [$v,$qty]){
            $this->api('POST','stock/variant/count',['product_id'=>$p->id,'variant_id'=>$v->id,'expected_revision'=>0,'actual_stock'=>$qty,'reason'=>'Physical count'])->assertOk();
        }
        $path='warehouse/'.$p->id.'/opening';$preview=$this->api('GET',$path)->assertOk()->assertJsonPath('stock_mode','variant')->json();
        $d=['expected_stock'=>10,'history_digest'=>$preview['history_digest'],'default_warehouse_id'=>$a->id,
            'allocations'=>[['variant_id'=>$v1->id,'warehouse_id'=>$a->id,'quantity'=>4],['variant_id'=>$v2->id,'warehouse_id'=>$a->id,'quantity'=>2],['variant_id'=>$v2->id,'warehouse_id'=>$b->id,'quantity'=>4]],
            'reason'=>'Counted locations','confirm_count'=>true,'request_key'=>(string)Str::uuid()];
        $this->api('POST',$path,$d)->assertOk()->assertJsonPath('stock',10);
        $this->api('POST',$path,$d)->assertOk()->assertJsonPath('receipt.replayed',true);
        $this->assertEquals(10,$p->fresh()->stock_quantity);
        $this->assertDatabaseHas('warehouse_stock_balances',['product_id'=>$p->id,'variant_key'=>$v1->id,'warehouse_id'=>$a->id,'quantity'=>4]);
        $this->assertDatabaseHas('warehouse_stock_balances',['product_id'=>$p->id,'variant_key'=>$v2->id,'warehouse_id'=>$b->id,'quantity'=>4]);
    }

    public function test_activation_default_off_and_nonzero_legacy_stock_rejected(): void
    {
        $p=$this->productFixture();$w=$this->location('LOC-C');
        config(['mobile_checkout.warehouse_stock_enabled'=>false]);
        $this->api('POST','warehouse/'.$p->id.'/activate',['warehouse_id'=>$w->id,'confirm_empty_product'=>true])->assertConflict();
        config(['mobile_checkout.warehouse_stock_enabled'=>true]);
        $p->adjustStock(2,'in','Legacy stock',$this->owner->id);
        $this->api('POST','warehouse/'.$p->id.'/activate',['warehouse_id'=>$w->id,'confirm_empty_product'=>true])->assertConflict();
        $this->assertFalse($p->fresh()->warehouse_tracking);
    }
    public function test_multistore_global_backup_and_role_mutation_denied(): void
    {
        Store::create(['name'=>'Other tenant','slug'=>'integrated-other-tenant','is_active'=>false]);
        $this->actingAs($this->owner)->get('/backup')->assertForbidden();
        $this->actingAs($this->owner)->post('/backup/create')->assertForbidden();
        $this->actingAs($this->owner)->get('/backup/nonexistent/download')->assertForbidden();
        $this->actingAs($this->owner)->post('/roles',['name'=>'invalid global mutation','permissions'=>[]])->assertForbidden();
    }
}
