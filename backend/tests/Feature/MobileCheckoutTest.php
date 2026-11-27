<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\MobileTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class MobileCheckoutTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private const EPOCH = 'f0cc6a44-1273-4ae3-8caa-d92ac815b20a';
    private Product $item;
    private string $token;
    private int $shiftId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
        config(['mobile_checkout.enabled' => true, 'mobile_checkout.epoch' => self::EPOCH]);
        $this->item = Product::create([
            'store_id' => $this->store->id, 'name' => 'Phase 3 simple product',
            'price' => 10000, 'stock_quantity' => 10, 'track_stock' => true,
            'has_variants' => false, 'has_modifiers' => false, 'is_active' => true,
        ]);
        $this->shiftId = $this->openShift($this->cashier)->id;
        $this->token = app(MobileTokens::class)->issue($this->cashier);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'request_key' => (string) Str::uuid(), 'epoch' => self::EPOCH, 'shift_id' => $this->shiftId,
            'items' => [['product_id' => $this->item->id, 'quantity' => 2]],
            'expected_total' => 20000, 'cash_tendered' => 25000,
        ], $overrides);
    }

    private function api(string $method, string $path, array $data = [], ?string $token = null)
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        return $this->json($method, '/api/v1'.$path, $data, [
            'Authorization' => 'Bearer '.($token ?? $this->token),
        ]);
    }

    private function assertNoSale(): void
    {
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('mobile_checkout_receipts', 0);
        $this->assertDatabaseMissing('stock_ledgers', ['product_id' => $this->item->id, 'type' => 'sale']);
        $this->assertEquals(10, $this->item->fresh()->stock_quantity);
    }

    public function test_replay_after_shift_close_keeps_one_sale_and_one_loyalty_credit(): void
    {
        $customer = Customer::create(['store_id' => $this->store->id, 'name' => 'Checkout test']);
        $payload = $this->payload(['customer_id' => $customer->id]);
        $first = $this->api('POST', '/checkout', $payload)->assertOk()
            ->assertJsonPath('replayed', false)->assertJsonPath('receipt.change', 5000)
            ->assertJsonPath('receipt.total', 20000)->assertJsonPath('receipt.payment_status', 'paid')
            ->json('receipt');
        $this->assertEquals(8, $this->item->fresh()->stock_quantity);
        $this->assertEquals(1, $customer->fresh()->total_transactions);
        DB::table('shifts')->where('id', $this->shiftId)->update(['status' => 'closed']);
        $this->api('POST', '/checkout', $payload)->assertOk()->assertJsonPath('replayed', true)
            ->assertJsonPath('receipt', $first);
        $this->api('GET', '/checkout/'.$payload['request_key'])->assertOk()->assertJsonPath('receipt', $first);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('mobile_checkout_receipts', 1);
        $this->assertEquals(1, DB::table('stock_ledgers')->where('product_id', $this->item->id)->where('type', 'sale')->count());
        $this->assertEquals(8, $this->item->fresh()->stock_quantity);
        $this->assertEquals(1, $customer->fresh()->total_transactions);
    }

    public function test_conflicting_payload_is_rejected_without_second_sale(): void
    {
        $payload = $this->payload();
        $this->api('POST', '/checkout', $payload)->assertOk();
        $this->api('POST', '/checkout', array_replace($payload, ['cash_tendered' => 30000]))->assertConflict();
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertEquals(8, $this->item->fresh()->stock_quantity);
    }

    public function test_quote_uses_server_price_tax_and_discount(): void
    {
        $this->configureStore(['tax_enabled' => true], ['tax_rate' => 10]);
        $payload = $this->payload(['discount_amount' => 1000, 'expected_total' => 20900]);
        $this->api('POST', '/checkout/quote', $payload)->assertOk()
            ->assertJsonPath('quote.subtotal', 20000)->assertJsonPath('quote.discount_amount', 1000)
            ->assertJsonPath('quote.tax_amount', 1900)->assertJsonPath('quote.total', 20900);
        $this->assertNoSale();
        $this->api('POST', '/checkout', $payload)->assertOk()->assertJsonPath('receipt.total', 20900);
    }

    public function test_stale_price_insufficient_stock_cash_and_invalid_items_leave_no_side_effects(): void
    {
        $this->api('POST', '/checkout', $this->payload(['expected_total' => 10000]))->assertConflict();
        $this->api('POST', '/checkout', $this->payload(['cash_tendered' => 10000]))->assertUnprocessable();
        $this->api('POST', '/checkout', $this->payload(['items' => [['product_id' => $this->item->id, 'quantity' => 11]]]))->assertUnprocessable();
        $this->api('POST', '/checkout', $this->payload(['items' => [['product_id' => $this->item->id, 'quantity' => 1, 'price' => 1]]]))->assertUnprocessable();
        $this->api('POST', '/checkout', $this->payload(['items' => array_fill(0, 2, ['product_id' => $this->item->id, 'quantity' => 1])]))->assertUnprocessable();
        $this->assertNoSale();
    }

    public function test_foreign_shift_product_customer_and_missing_write_permission(): void
    {
        $foreign = Store::create(['name' => 'Foreign test', 'slug' => 'phase3-foreign', 'currency' => 'IDR']);
        $foreignUser = User::factory()->create(['store_id' => $foreign->id]);
        $foreignUser->assignRole('cashier');
        $foreignShift = $this->openShift($foreignUser);
        $foreignProduct = Product::create(['store_id' => $foreign->id, 'name' => 'Foreign product', 'price' => 10000]);
        $foreignCustomer = Customer::create(['store_id' => $foreign->id, 'name' => 'Foreign customer']);
        $this->api('POST', '/checkout', $this->payload(['shift_id' => $foreignShift->id]))->assertConflict();
        $this->api('POST', '/checkout', $this->payload(['items' => [['product_id' => $foreignProduct->id, 'quantity' => 2]]]))->assertUnprocessable();
        $this->api('POST', '/checkout', $this->payload(['customer_id' => $foreignCustomer->id]))->assertNotFound();
        $restricted = User::factory()->create(['store_id' => $this->store->id]);
        $restricted->givePermissionTo(\Spatie\Permission\Models\Permission::findByName('access_pos','web'));
        $this->api('POST', '/checkout', $this->payload(), app(MobileTokens::class)->issue($restricted))->assertForbidden();
        $this->assertNoSale();
    }

    public function test_key_is_scoped_to_operator_and_receipt_is_not_visible_to_another_operator(): void
    {
        $payload = $this->payload();
        $this->api('POST', '/checkout', $payload)->assertOk();
        $token = app(MobileTokens::class)->issue($this->manager);
        $shift = $this->openShift($this->manager);
        $this->api('GET', '/checkout/'.$payload['request_key'], [], $token)->assertNotFound();
        $this->api('POST', '/checkout', array_replace($payload, ['shift_id' => $shift->id]), $token)->assertOk();
        $this->assertDatabaseCount('orders', 2);
        $this->assertDatabaseCount('mobile_checkout_receipts', 2);
        $this->assertEquals(6, $this->item->fresh()->stock_quantity);
    }

    public function test_disabled_feature_and_no_active_shift(): void
    {
        config(['mobile_checkout.enabled' => false]);
        $this->api('GET', '/checkout/capabilities')->assertOk()->assertJsonPath('checkout_enabled', false);
        $this->api('POST', '/checkout', $this->payload())->assertForbidden();
        config(['mobile_checkout.enabled' => true, 'mobile_checkout.epoch' => self::EPOCH]);
        DB::table('shifts')->where('id', $this->shiftId)->update(['status' => 'closed']);
        $this->api('GET', '/shift/current')->assertOk()->assertJsonPath('shift', null);
        $this->api('POST', '/checkout', $this->payload())->assertConflict();
        $this->assertNoSale();
    }

    public function test_write_failure_rolls_back_order_payment_stock_and_receipt(): void
    {
        // Inject an exception after order creation while the payment row is being written.
        \App\Models\Payment::creating(fn () => throw new \RuntimeException('injected payment failure'));
        $payload = $this->payload();
        $this->api('POST', '/checkout', $payload)->assertStatus(500);
        $this->assertNoSale();
    }

    public function test_abandon_seals_key_and_never_creates_a_sale(): void
    {
        $payload = $this->payload();
        $path = '/checkout/'.$payload['request_key'].'/abandon';
        $this->api('POST', $path, ['epoch' => self::EPOCH])->assertUnprocessable();
        $this->api('POST', $path, ['confirm_no_sale' => true, 'epoch' => self::EPOCH])->assertOk()
            ->assertJsonPath('receipt.outcome', 'abandoned')->assertJsonPath('replayed', false);
        $this->api('POST', '/checkout', $payload)->assertConflict();
        $this->api('POST', $path, ['confirm_no_sale' => true, 'epoch' => self::EPOCH])->assertOk()->assertJsonPath('replayed', true);
        $this->api('GET', '/checkout/'.$payload['request_key'])->assertOk()
            ->assertJsonPath('receipt.outcome', 'abandoned');
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('mobile_checkout_receipts', 1);
        $this->assertEquals(10, $this->item->fresh()->stock_quantity);
    }

    public function test_abandon_after_payment_preserves_paid_receipt(): void
    {
        $payload = $this->payload();
        $receipt = $this->api('POST', '/checkout', $payload)->assertOk()->json('receipt');
        config(['mobile_checkout.enabled' => false]);
        $this->api('POST', '/checkout/'.$payload['request_key'].'/abandon', ['confirm_no_sale' => true, 'epoch' => self::EPOCH])
            ->assertOk()->assertJsonPath('receipt', $receipt);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertEquals(8, $this->item->fresh()->stock_quantity);
    }

    public function test_generation_change_blocks_old_pending_checkout_and_abandon(): void
    {
        $payload = $this->payload();
        config(['mobile_checkout.epoch' => '1a2b3c4d-1234-4567-89ab-123456789abc']);
        $this->api('POST', '/checkout', $payload)->assertConflict();
        $this->api('POST', '/checkout/'.$payload['request_key'].'/abandon',
            ['confirm_no_sale' => true, 'epoch' => self::EPOCH])->assertConflict();
        $this->assertNoSale();
        config(['mobile_checkout.epoch' => null]);
        $this->api('GET', '/checkout/capabilities')->assertJsonPath('checkout_enabled', false);
        $this->api('POST', '/checkout', $payload)->assertForbidden();
    }

    public function test_lookup_distinguishes_historical_payment_from_current_refund_or_deleted_order(): void
    {
        $payload = $this->payload();
        $receipt = $this->api('POST', '/checkout', $payload)->assertOk()->json('receipt');
        $path = '/checkout/'.$payload['request_key'];
        $this->api('GET', $path)->assertOk()->assertJsonPath('receipt', $receipt)
            ->assertJsonPath('current_order.state', 'found')
            ->assertJsonPath('current_order.payment_status', 'paid');
        DB::table('orders')->where('id', $receipt['order_id'])
            ->update(['payment_status' => 'refunded', 'status' => 'cancelled']);
        $this->api('GET', $path)->assertOk()->assertJsonPath('receipt', $receipt)
            ->assertJsonPath('current_order.payment_status', 'refunded');
        DB::table('orders')->where('id', $receipt['order_id'])->update(['deleted_at' => now()]);
        $this->api('GET', $path)->assertOk()->assertJsonPath('current_order.state', 'deleted');
    }

    public function test_expanded_checkout_defaults_disabled_and_preserves_v1(): void
    {
        $payload=$this->payload(['contract_version'=>2,'order_type'=>'takeaway']);
        $this->api('POST','/checkout',$payload)->assertForbidden();
        $this->assertNoSale();
        $this->api('POST','/checkout',$this->payload())->assertOk();
    }

    public function test_expanded_voucher_checkout_replays_and_binds_contract(): void
    {
        config(['mobile_checkout.expanded_enabled'=>true]);
        $voucher=$this->voucher(['value'=>10,'usage_limit'=>1]);
        $payload=$this->payload(['contract_version'=>2,'order_type'=>'takeaway',
            'discount_id'=>$voucher->id,'expected_total'=>18000]);
        $this->api('POST','/checkout/quote',$payload)->assertOk()->assertJsonPath('quote.total',18000);
        $this->assertNoSale();
        $receipt=$this->api('POST','/checkout',$payload)->assertOk()->assertJsonPath('receipt.contract_version',2)->json('receipt');
        $this->api('POST','/checkout',$payload)->assertOk()->assertJsonPath('receipt',$receipt);
        $this->api('POST','/checkout',array_replace($payload,['order_type'=>'delivery']))->assertConflict();
        $legacy=$payload;unset($legacy['contract_version'],$legacy['order_type'],$legacy['discount_id']);
        $this->api('POST','/checkout',$legacy)->assertConflict();
        $this->assertDatabaseCount('orders',1);
        $this->assertDatabaseCount('payments',1);
        $this->assertEquals(1,$voucher->fresh()->usage_count);
        $this->assertEquals(8,$this->item->fresh()->stock_quantity);
    }

    public function test_expanded_variant_price_and_required_variant(): void
    {
        config(['mobile_checkout.expanded_enabled'=>true]);
        $this->item->update(['has_variants'=>true]);
        $variant=$this->item->variants()->create(['name'=>'Large','price'=>15000,'is_active'=>true]);
        $payload=$this->payload(['contract_version'=>2,'order_type'=>'takeaway',
            'items'=>[['product_id'=>$this->item->id,'quantity'=>1]],'expected_total'=>15000]);
        $this->api('POST','/checkout/quote',$payload)->assertUnprocessable();
        $payload['items'][0]['variant_id']=$variant->id;
        $this->api('POST','/checkout/quote',$payload)->assertOk()->assertJsonPath('quote.total',15000);
        $this->api('POST','/checkout',$payload)->assertOk();
        $this->assertDatabaseHas('order_items',['product_id'=>$this->item->id,'variant_id'=>$variant->id]);
        $this->assertEquals(9,$this->item->fresh()->stock_quantity);
    }

    public function test_expanded_voucher_reservation_rolls_back_if_payment_fails(): void
    {
        config(['mobile_checkout.expanded_enabled'=>true]);
        $voucher=$this->voucher(['value'=>10,'usage_limit'=>1]);
        \App\Models\Payment::creating(fn()=>throw new \RuntimeException('injected payment failure'));
        $this->api('POST','/checkout',$this->payload(['contract_version'=>2,'order_type'=>'takeaway',
            'discount_id'=>$voucher->id,'expected_total'=>18000]))->assertStatus(500);
        $this->assertNoSale();
        $this->assertEquals(0,$voucher->fresh()->usage_count);
    }

    public function test_checkout_rejects_discount_without_web_permission_even_with_pos_access(): void
    {
        $restricted = User::factory()->create(['store_id' => $this->store->id]);
        foreach (['access_pos', 'create_order'] as $name) {
            $restricted->givePermissionTo(\Spatie\Permission\Models\Permission::findByName($name, 'web'));
        }
        $shift = $this->openShift($restricted);
        $token = app(MobileTokens::class)->issue($restricted);
        $payload = $this->payload(['shift_id' => $shift->id, 'discount_amount' => 1000, 'expected_total' => 19000]);
        $this->api('POST', '/checkout/quote', $payload, $token)->assertForbidden();
        $this->api('POST', '/checkout', $payload, $token)->assertForbidden();
        $this->assertNoSale();
    }

}
