<?php

namespace Tests\Feature;

use App\Models\{Order,Product,StockLedger};
use App\Services\{MobileTokens,OrderException,OrderService,VariantStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class VariantStockPolicyTest extends TestCase
{
    use PosFixtures,RefreshDatabase;
    private const EPOCH='f0cc6a44-1273-4ae3-8caa-d92ac815b20a';
    protected function setUp(): void
    {
        parent::setUp();$this->bootPos();
        config(['mobile_checkout.enabled'=>true,'mobile_checkout.operations_enabled'=>true,
            'mobile_checkout.variant_stock_enabled'=>true,'mobile_checkout.epoch'=>self::EPOCH]);
    }
    private function api(string $path,array $data)
    {
        $this->app['auth']->forgetGuards();$this->app['auth']->shouldUse('web');
        return $this->postJson('/api/v1/operations/'.$path,$data+['epoch'=>self::EPOCH,'request_key'=>(string)Str::uuid()],
            ['Authorization'=>'Bearer '.app(MobileTokens::class)->issue($this->owner)]);
    }
    private function fixture(int $stock=0): array
    {
        $p=Product::create(['store_id'=>$this->store->id,'name'=>'Variant stock fixture','price'=>10000,
            'stock_quantity'=>$stock,'track_stock'=>true,'is_active'=>true,'has_variants'=>true]);
        return [$p,$p->variants()->create(['name'=>'A','price'=>10000]),$p->variants()->create(['name'=>'B','price'=>15000])];
    }
    public function test_activation_default_off_and_refuses_existing_stock(): void
    {
        [$p]=$this->fixture(4);
        config(['mobile_checkout.variant_stock_enabled'=>false]);
        $this->api('stock/variant/'.$p->id.'/activate',['confirm_empty_product'=>true])->assertConflict();
        config(['mobile_checkout.variant_stock_enabled'=>true]);
        $this->api('stock/variant/'.$p->id.'/activate',['confirm_empty_product'=>true])->assertConflict();
        $this->assertSame('product',$p->fresh()->stock_mode);
    }
    public function test_revision_guard_replay_and_legacy_adjustment_block(): void
    {
        [$p,$a,$b]=$this->fixture();
        $this->api('stock/variant/'.$p->id.'/activate',['confirm_empty_product'=>true])->assertOk();
        $data=['product_id'=>$p->id,'variant_id'=>$a->id,'expected_revision'=>0,'actual_stock'=>4,
            'reason'=>'Count','request_key'=>(string)Str::uuid()];
        $this->api('stock/variant/count',$data)->assertOk()->assertJsonPath('stock',4)->assertJsonPath('revision',1);
        $this->api('stock/variant/count',$data)->assertOk()->assertJsonPath('receipt.replayed',true);
        $this->api('stock/variant/count',array_replace($data,['request_key'=>(string)Str::uuid(),'actual_stock'=>5]))->assertConflict();
        $this->assertEquals(4,$p->fresh()->stock_quantity);
        $this->assertEquals(0,$b->fresh()->stock_quantity);
        $this->assertDatabaseHas('stock_ledgers',['product_id'=>$p->id,'variant_id'=>$a->id,'quantity'=>4,
            'quantity_before'=>0,'quantity_after'=>4,'variant_quantity_before'=>0,'variant_quantity_after'=>4,'variant_stock_revision'=>1]);
        $this->expectException(OrderException::class);
        $p->fresh()->adjustStock(1,'in');
    }
    public function test_shared_sale_and_refund_preserve_exact_variant_balance(): void
    {
        [$p,$a,$b]=$this->fixture();
        DB::transaction(function()use($p,$a,$b){
            $locked=Product::lockForUpdate()->findOrFail($p->id);$svc=app(VariantStock::class);
            $svc->activate($locked,$this->owner);
            $svc->move($locked,$a->id,3,'opname',$this->owner,'Count');
            $svc->move($locked,$b->id,5,'opname',$this->owner,'Count');
        });
        $shift=$this->openShift($this->owner);
        $svc=app(OrderService::class);
        $order=$svc->create($this->owner,$shift,['items'=>[$this->line($p,2,['variant_id'=>$a->id])],'order_type'=>'takeaway']);
        $svc->pay($order,$this->owner,[['payment_method'=>'cash','amount'=>20000]]);
        $this->assertEquals(6,$p->fresh()->stock_quantity);
        $this->assertEquals(1,$a->fresh()->stock_quantity);
        $this->assertEquals(5,$b->fresh()->stock_quantity);
        config(['mobile_checkout.variant_stock_enabled'=>false]);
        $svc->refund(Order::findOrFail($order->id),$this->owner,'Returned');
        $this->assertEquals(8,$p->fresh()->stock_quantity);
        $this->assertEquals(3,$a->fresh()->stock_quantity);
        $this->assertEquals(5,$b->fresh()->stock_quantity);
        $this->assertDatabaseHas('stock_ledgers',['product_id'=>$p->id,'variant_id'=>$a->id,'type'=>'refund','quantity'=>2,'variant_stock_revision'=>3]);
    }
}
