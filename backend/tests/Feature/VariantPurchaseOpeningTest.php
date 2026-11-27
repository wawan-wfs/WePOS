<?php
namespace Tests\Feature;

use App\Models\{Product,PurchaseOrder,StockLedger,Supplier};
use App\Services\{MobileTokens,OrderException,PurchaseDraftService,VariantStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class VariantPurchaseOpeningTest extends TestCase
{
    use PosFixtures,RefreshDatabase;
    private const EPOCH='f0cc6a44-1273-4ae3-8caa-d92ac815b20a';

    protected function setUp(): void
    {
        parent::setUp();$this->bootPos();
        config(['mobile_checkout.enabled'=>true,'mobile_checkout.operations_enabled'=>true,
            'mobile_checkout.variant_stock_enabled'=>true,'mobile_checkout.variant_opening_enabled'=>true,
            'mobile_checkout.epoch'=>self::EPOCH]);
    }
    private function makeProduct(string $name='Variant warehouse fixture'): array
    {
        $p=Product::create(['store_id'=>$this->store->id,'name'=>$name,'price'=>10000,
            'stock_quantity'=>0,'track_stock'=>true,'is_active'=>true,'has_variants'=>true]);
        return [$p,$p->variants()->create(['name'=>'S','price'=>10000]),$p->variants()->create(['name'=>'L','price'=>12000])];
    }
    private function api(string $method,string $path,array $data=[])
    {
        $this->app['auth']->forgetGuards();$this->app['auth']->shouldUse('web');
        return $this->json($method,'/api/v1/operations/'.$path,$data+['epoch'=>self::EPOCH,'request_key'=>(string)Str::uuid()],
            ['Authorization'=>'Bearer '.app(MobileTokens::class)->issue($this->owner)]);
    }
    private function activate(Product $p): void
    {
        DB::transaction(fn()=>app(VariantStock::class)->activate(Product::whereKey($p->id)->lockForUpdate()->firstOrFail(),$this->owner));
    }
    private function supplier(): Supplier
    {
        return Supplier::create(['store_id'=>$this->store->id,'name'=>'Variant warehouse supplier','phone'=>'0210000000','status'=>'active']);
    }
    public function test_purchase_two_variants_and_receive_exactly_once(): void
    {
        [$p,$a,$b]=$this->makeProduct();$this->activate($p);
        $po=app(PurchaseDraftService::class)->create($this->owner,['supplier_id'=>$this->supplier()->id,
            'expected_date'=>'2026-12-10','items'=>[
                ['product_id'=>$p->id,'variant_id'=>$a->id,'quantity'=>2,'unit_price'=>'10.25'],
                ['product_id'=>$p->id,'variant_id'=>$b->id,'quantity'=>3,'unit_price'=>'12.50'],
            ]]);
        $this->assertSame('58.00',$po->fresh()->total);
        $this->assertTrue($po->markReceived($this->owner->id));
        $this->assertFalse($po->markReceived($this->owner->id));
        $this->assertEquals(5,$p->fresh()->stock_quantity);
        $this->assertEquals(2,$a->fresh()->stock_quantity);
        $this->assertEquals(3,$b->fresh()->stock_quantity);
        $this->assertSame('12.50',$b->fresh()->cost_price);
        $this->assertDatabaseHas('stock_ledgers',['product_id'=>$p->id,'variant_id'=>$b->id,'reference_type'=>'purchase_order',
            'reference_id'=>$po->id,'quantity'=>3,'unit_cost'=>'12.50']);
        $this->assertEquals(2,StockLedger::where('reference_type','purchase_order')->where('reference_id',$po->id)->count());
    }
    public function test_purchase_mismatched_variant_rejected(): void
    {
        [$p]=$this->makeProduct();[$other,$v]=$this->makeProduct('Foreign parent');$this->activate($p);
        $this->expectException(OrderException::class);
        app(PurchaseDraftService::class)->create($this->owner,['supplier_id'=>$this->supplier()->id,
            'expected_date'=>'2026-12-10','items'=>[['product_id'=>$p->id,'variant_id'=>$v->id,'quantity'=>1,'unit_price'=>'10.00']]]);
    }
    public function test_opening_preserves_aggregate_and_is_idempotent(): void
    {
        [$p,$a,$b]=$this->makeProduct();
        DB::transaction(fn()=>$p->adjustStock(7,'in','Opening fixture',$this->owner->id));
        $path='stock/variant/'.$p->id.'/opening';
        $preview=$this->api('GET',$path)->assertOk()->json();
        $data=['expected_stock'=>7,'expected_ledger_id'=>$preview['expected_ledger_id'],'expected_source_hash'=>$preview['expected_source_hash'],
            'confirm_physical_count'=>true,'request_key'=>(string)Str::uuid(),
            'allocations'=>[['variant_id'=>$a->id,'quantity'=>3],['variant_id'=>$b->id,'quantity'=>4]]];
        $this->api('POST',$path,$data)->assertOk()->assertJsonPath('aggregate',7);
        $this->api('POST',$path,$data)->assertOk()->assertJsonPath('receipt.replayed',true);
        $this->assertEquals(7,$p->fresh()->stock_quantity);
        $this->assertEquals(3,$a->fresh()->stock_quantity);
        $this->assertEquals(4,$b->fresh()->stock_quantity);
        $this->assertDatabaseHas('variant_opening_allocations',['product_id'=>$p->id,'aggregate'=>7]);
        $this->assertEquals(1,StockLedger::where('product_id',$p->id)->count());
    }
    public function test_opening_rejects_stale_ledger_and_disabled_flag(): void
    {
        [$p,$a,$b]=$this->makeProduct();
        DB::transaction(fn()=>$p->adjustStock(7,'in','Opening fixture',$this->owner->id));
        $path='stock/variant/'.$p->id.'/opening';
        $preview=$this->api('GET',$path)->assertOk()->json();
        $data=['expected_stock'=>7,'expected_ledger_id'=>$preview['expected_ledger_id'],'expected_source_hash'=>$preview['expected_source_hash'],
            'confirm_physical_count'=>true,'allocations'=>[['variant_id'=>$a->id,'quantity'=>3],['variant_id'=>$b->id,'quantity'=>4]]];
        config(['mobile_checkout.variant_opening_enabled'=>false]);
        $this->api('POST',$path,$data)->assertConflict();
        config(['mobile_checkout.variant_opening_enabled'=>true]);
        DB::transaction(function()use($p){
            $p->fresh()->adjustStock(1,'in','Late change',$this->owner->id);
            $p->fresh()->adjustStock(-1,'out','Reverted quantity',$this->owner->id);
        });
        $this->api('POST',$path,$data)->assertConflict();
        $this->assertSame('product',$p->fresh()->stock_mode);
        $this->assertDatabaseMissing('variant_opening_allocations',['product_id'=>$p->id]);
    }
}
