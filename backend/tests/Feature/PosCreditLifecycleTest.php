<?php
namespace Tests\Feature;

use App\Models\{Customer,Order,Product};
use App\Services\{FinanceAuthorizations,PosCreditSales,HistoricalTender,OrderException};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

final class PosCreditLifecycleTest extends TestCase
{
    use RefreshDatabase,PosFixtures;

    private function draft(string $kind,int $id,string $amount,array $extra=[]): array
    {
        return app(FinanceAuthorizations::class)->draft($this->manager,[
            'kind'=>$kind,'subject_id'=>$id,'amount'=>$amount,'request_key'=>(string)Str::uuid(),
            'document_ref'=>strtoupper(Str::random(16)),'document_sha256'=>hash('sha256',(string)Str::uuid()),'reason'=>'Independent approval fixture',
        ]+$extra);
    }
    private function approve(array $a): void
    {
        app(FinanceAuthorizations::class)->decide($this->owner,$a['id'],'approve','Evidence reviewed');
    }
    private function setupFinance(): Product
    {
        $this->bootPos();
        $this->manager->givePermissionTo(['view_finance','manage_expenses','access_pos','refund_orders']);
        $this->owner->givePermissionTo(['view_finance','manage_expenses','access_pos','refund_orders']);
        $this->openShift($this->cashier);
        return Product::create(['store_id'=>$this->store->id,'name'=>'Credit fixture','price'=>10000,'stock_quantity'=>10,'track_stock'=>true,'is_active'=>true]);
    }
    public function test_credit_collection_and_void_do_not_create_cash_tender(): void
    {
        $p=$this->setupFinance();
        config(['mobile_checkout.pos_credit_enabled'=>true,'mobile_checkout.pos_credit_limit_minor'=>10000000]);
        $customer=Customer::create(['store_id'=>$this->store->id,'name'=>'Credit customer']);
        $created=$this->createOrder($this->cashier,[$this->line($p)],['customer_id'=>$customer->id])->assertOk();
        $id=(int)$created->json('order.id');
        $preview=app(PosCreditSales::class)->preview($this->manager,$id);
        $a=$this->draft('pos_credit_issue',$id,$preview['amount'],['source_digest'=>$preview['source_digest'],'due_date'=>today()->addDays(30)->toDateString()]);
        $this->approve($a);
        $this->assertSame('open',Order::findOrFail($id)->credit_state);
        $this->assertSame(9,(int)$p->fresh()->stock_quantity);
        $this->assertDatabaseMissing('payments',['order_id'=>$id]);
        $this->payOrder($this->cashier,$id,[['payment_method'=>'cash','amount'=>10000]])->assertStatus(409);
        $c=$this->draft('pos_credit_collection',$id,'4000.00');$this->approve($c);
        $this->assertSame('partial',Order::findOrFail($id)->credit_state);
        $s=app(PosCreditSales::class)->aging($this->owner);
        $this->assertSame(600000,$s['total_minor']);
        try{$this->draft('pos_credit_void',$id,'10000.00');$this->fail('Void must reject active collection');}
        catch(OrderException $e){$this->assertSame(409,$e->status);}
        $entry=DB::table('pos_credit_entries')->where('authorization_id',$c['id'])->first();
        config(['mobile_checkout.pos_credit_enabled'=>false]);
        $this->approve($this->draft('pos_credit_reverse',(int)$entry->id,'4000.00'));
        $this->approve($this->draft('pos_credit_void',$id,'10000.00'));
        $this->assertSame('void',Order::findOrFail($id)->credit_state);
        $this->assertSame(10,(int)$p->fresh()->stock_quantity);
        $this->assertDatabaseMissing('payments',['order_id'=>$id]);
        $this->assertSame(0,app(PosCreditSales::class)->aging($this->owner)['total_minor']);
    }
    public function test_mixed_credit_cash_collection_reversal_and_void_preserve_drawer(): void
    {
        $p=$this->setupFinance();
        config(['mobile_checkout.pos_credit_enabled'=>true,'mobile_checkout.pos_credit_cash_enabled'=>true,'mobile_checkout.pos_credit_limit_minor'=>10000000]);
        $shift=$this->openShift($this->manager);
        $customer=Customer::create(['store_id'=>$this->store->id,'name'=>'Mixed customer']);
        $id=(int)$this->createOrder($this->manager,[$this->line($p)],['customer_id'=>$customer->id])->assertOk()->json('order.id');
        $preview=app(PosCreditSales::class)->preview($this->manager,$id);
        $this->approve($this->draft('pos_credit_issue',$id,$preview['amount'],['source_digest'=>$preview['source_digest'],'due_date'=>today()->addDays(30)->toDateString(),'credit_cash_minor'=>300000,'credit_shift_id'=>$shift->id]));
        $this->assertSame(700000,app(PosCreditSales::class)->aging($this->owner)['total_minor']);
        $c=$this->draft('pos_credit_collection',$id,'2000.00',['credit_shift_id'=>$shift->id]);$this->approve($c);
        $this->assertSame(500000,app(PosCreditSales::class)->aging($this->owner)['total_minor']);
        $this->assertSame(500000,app(\App\Services\CreditCashEvidence::class)->shiftSummary($shift->fresh())['cash_in_minor']);
        $entry=DB::table('pos_credit_entries')->where('authorization_id',$c['id'])->first();
        config(['mobile_checkout.pos_credit_enabled'=>false,'mobile_checkout.pos_credit_cash_enabled'=>false]);
        $this->approve($this->draft('pos_credit_reverse',(int)$entry->id,'2000.00',['credit_shift_id'=>$shift->id]));
        $this->approve($this->draft('pos_credit_void',$id,'7000.00',['credit_shift_id'=>$shift->id]));
        $this->assertSame(0,app(\App\Services\CreditCashEvidence::class)->shiftSummary($shift->fresh())['net_minor']);
        $this->assertSame(0,app(PosCreditSales::class)->aging($this->owner)['total_minor']);
        $this->assertSame(10,(int)$p->fresh()->stock_quantity);
        $this->assertDatabaseMissing('payments',['order_id'=>$id]);
    }
    public function test_approved_historical_tender_does_not_move_stock_again(): void
    {
        $p=$this->setupFinance();
        config(['mobile_checkout.accounting_journal_enabled'=>false,'mobile_checkout.historical_tender_enabled'=>true]);
        $id=$this->sale($this->cashier,[$this->line($p)]);
        $stock=(int)$p->fresh()->stock_quantity;
        $this->assertDatabaseMissing('accounting_entries',['order_id'=>$id]);
        $preview=app(HistoricalTender::class)->preview($this->manager,$id);
        $a=$this->draft('historical_tender',$id,$preview['amount'],['source_digest'=>$preview['source_digest']]);
        $this->approve($a);$this->approve($a);
        $this->assertDatabaseHas('accounting_entries',['order_id'=>$id,'kind'=>'sale']);
        $this->assertSame(1,DB::table('accounting_entries')->where('order_id',$id)->count());
        $this->assertSame($stock,(int)$p->fresh()->stock_quantity);
    }
}
