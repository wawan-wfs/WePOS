<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Shift;
use App\Models\User;
use App\Services\MobileTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class MobileOperationsPilotTest extends TestCase
{
    use PosFixtures, RefreshDatabase;
    private const EPOCH='f0cc6a44-1273-4ae3-8caa-d92ac815b20a';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
        config(['mobile_checkout.enabled'=>true,'mobile_checkout.operations_enabled'=>true,'mobile_checkout.epoch'=>self::EPOCH]);
    }

    private function callMobile(User $user,string $method,string $path,array $data=[])
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        return $this->json($method,'/api/v1'.$path,$data+['epoch'=>self::EPOCH,'request_key'=>(string)\Illuminate\Support\Str::uuid()],
            ['Authorization'=>'Bearer '.app(MobileTokens::class)->issue($user)]);
    }

    public function test_default_off_and_epoch_mismatch(): void
    {
        config(['mobile_checkout.operations_enabled'=>false]);
        $this->callMobile($this->owner,'GET','/operations/capabilities')->assertOk()->assertJsonPath('enabled',false);
        $this->callMobile($this->owner,'POST','/operations/shift/open',['opening_cash'=>100000])->assertForbidden();
        config(['mobile_checkout.operations_enabled'=>true]);
        $this->callMobile($this->owner,'POST','/operations/shift/open',['opening_cash'=>100000,'epoch'=>'old'])->assertConflict();
        $this->assertDatabaseCount('shifts',0);
    }

    public function test_shift_open_close_refuses_stale_id(): void
    {
        $id=$this->callMobile($this->owner,'POST','/operations/shift/open',['opening_cash'=>100000])->assertOk()->json('shift_id');
        $this->callMobile($this->owner,'POST','/operations/shift/open',['opening_cash'=>100000])->assertConflict();
        $this->callMobile($this->owner,'POST','/operations/shift/close',['shift_id'=>$id,'closing_cash'=>100000])->assertOk();
        $new=$this->callMobile($this->owner,'POST','/operations/shift/open',['opening_cash'=>200000])->assertOk()->json('shift_id');
        $this->callMobile($this->owner,'POST','/operations/shift/close',['shift_id'=>$id,'closing_cash'=>100000])->assertConflict();
        $this->assertSame('open',Shift::findOrFail($new)->status);
    }

    public function test_stock_count_rolls_back_on_stale_second_line(): void
    {
        $make=fn($name)=>Product::create(['store_id'=>$this->store->id,'name'=>$name,'price'=>1000,
            'track_stock'=>true,'stock_quantity'=>10,'is_active'=>true]);
        $a=$make('Count A');$b=$make('Count B');
        $data=['reason'=>'Physical count','items'=>[
            ['product_id'=>$a->id,'expected_stock'=>10,'actual_stock'=>8],
            ['product_id'=>$b->id,'expected_stock'=>9,'actual_stock'=>7],
        ]];
        $this->callMobile($this->owner,'POST','/operations/stock/count',$data)->assertConflict();
        $this->assertEquals(10,$a->fresh()->stock_quantity);
        $data['items'][1]['expected_stock']=10;
        $this->callMobile($this->owner,'POST','/operations/stock/count',$data)->assertOk()->assertJsonCount(2,'changes');
        $this->callMobile($this->owner,'POST','/operations/stock/count',$data)->assertConflict();
        $this->assertEquals(8,$a->fresh()->stock_quantity);
        $this->assertEquals(7,$b->fresh()->stock_quantity);
    }

    public function test_cash_refund_cannot_be_repeated_or_record_noncash(): void
    {
        $p=Product::create(['store_id'=>$this->store->id,'name'=>'Refund safety','price'=>10000,
            'track_stock'=>true,'stock_quantity'=>10,'is_active'=>true]);
        $this->openShift($this->owner);
        $order=$this->sale($this->owner,[$this->line($p)],method:'cash');
        $card=$this->sale($this->owner,[$this->line($p)],method:'card');
        $data=['amount'=>10000,'reason'=>'Returned','confirm_cash_returned'=>true];
        $this->callMobile($this->owner,'POST','/operations/orders/'.$card.'/cash-refund',$data)->assertConflict();
        $this->callMobile($this->owner,'POST','/operations/orders/'.$order.'/cash-refund',$data)->assertOk()
            ->assertJsonPath('payment_status','refunded');
        $this->callMobile($this->owner,'POST','/operations/orders/'.$order.'/cash-refund',$data)->assertConflict();
        $this->assertDatabaseCount('refunds',1);
        $this->assertEquals(9,$p->fresh()->stock_quantity);
    }

    public function test_reconciliation_detects_missing_payment_without_correction(): void
    {
        $p=Product::create(['store_id'=>$this->store->id,'name'=>'Reconcile fixture','price'=>10000,'is_active'=>true]);
        $this->openShift($this->owner);
        $id=$this->sale($this->owner,[$this->line($p)]);
        $this->callMobile($this->owner,'GET','/insights/reconciliation')->assertOk()->assertJsonPath('summary.mismatches',0);
        \App\Models\Payment::where('order_id',$id)->update(['amount'=>9000]);
        $this->callMobile($this->owner,'GET','/insights/reconciliation')->assertOk()
            ->assertJsonPath('summary.mismatches',1)->assertJsonPath('mismatches.0.id',$id);
        $this->assertDatabaseHas('payments',['order_id'=>$id,'amount'=>9000]);
    }

    public function test_operation_key_replay_and_terminal_abandonment(): void
    {
        $key=(string)\Illuminate\Support\Str::uuid();
        $payload=['opening_cash'=>100000,'request_key'=>$key];
        $first=$this->callMobile($this->owner,'POST','/operations/shift/open',$payload)->assertOk()->json('receipt');
        $this->callMobile($this->owner,'POST','/operations/shift/open',$payload)->assertOk()
            ->assertJsonPath('receipt.result',$first['result'])->assertJsonPath('receipt.replayed',true);
        $this->callMobile($this->owner,'POST','/operations/shift/open',array_replace($payload,['opening_cash'=>200000]))->assertConflict();
        $this->callMobile($this->cashier,'GET','/operations/receipts/'.$key)->assertNotFound();
        $this->callMobile($this->owner,'GET','/operations/receipts/'.$key)->assertOk()->assertJsonPath('result',$first['result']);
        $other=(string)\Illuminate\Support\Str::uuid();
        $this->callMobile($this->owner,'POST','/operations/receipts/'.$other.'/abandon',['confirm_no_action'=>true])
            ->assertOk()->assertJsonPath('outcome','abandoned');
        $this->callMobile($this->owner,'POST','/operations/shift/open',['opening_cash'=>100000,'request_key'=>$other])->assertConflict();
        $this->assertDatabaseCount('shifts',1);
        $this->assertDatabaseCount('mobile_operation_receipts',2);
    }
}
