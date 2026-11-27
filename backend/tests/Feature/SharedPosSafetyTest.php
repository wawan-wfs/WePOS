<?php

namespace Tests\Feature;

use App\Models\Modifier;
use App\Models\ModifierOption;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Services\OrderException;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class SharedPosSafetyTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    private Product $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
        $this->item = Product::create([
            'store_id' => $this->store->id, 'name' => 'Shared safety fixture',
            'price' => 10000, 'stock_quantity' => 10, 'track_stock' => true,
            'is_active' => true,
        ]);
    }

    public function test_closed_original_shift_refuses_payment_without_mutation(): void
    {
        $shift = $this->openShift($this->cashier);
        $id = $this->createOrder($this->cashier, [$this->line($this->item)])->assertOk()->json('order.id');
        $shift->close(100000);
        $this->payOrder($this->cashier, $id, [['payment_method' => 'cash', 'amount' => 10000]])->assertConflict();
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseHas('orders', ['id' => $id, 'payment_status' => 'unpaid']);
        $this->assertEquals(10, $this->item->fresh()->stock_quantity);
    }

    public function test_inactive_variant_is_refused_by_shared_price(): void
    {
        $variant = ProductVariant::create([
            'product_id' => $this->item->id, 'name' => 'Inactive option',
            'price' => 1, 'is_active' => false,
        ]);
        $this->expectException(OrderException::class);
        app(OrderService::class)->price($this->store, [$this->line($this->item, 1, ['variant_id' => $variant->id])]);
    }

    public function test_foreign_modifier_attached_to_product_is_refused(): void
    {
        $other = Store::create(['name' => 'Foreign', 'slug' => 'shared-safety-other']);
        $modifier = Modifier::create(['store_id' => $other->id, 'name' => 'Foreign', 'is_active' => true]);
        $option = ModifierOption::create(['modifier_id' => $modifier->id, 'name' => 'Foreign', 'price' => 1, 'is_active' => true]);
        $this->item->modifiers()->attach($modifier->id);
        $this->expectException(OrderException::class);
        app(OrderService::class)->price($this->store, [$this->line($this->item, 1,
            ['modifiers' => [['modifier_option_id' => $option->id]]])]);
    }

    public function test_duplicate_modifier_is_refused(): void
    {
        $modifier = Modifier::create(['store_id' => $this->store->id, 'name' => 'Extra', 'max_selections' => 4, 'is_active' => true]);
        $option = ModifierOption::create(['modifier_id' => $modifier->id, 'name' => 'Extra', 'price' => 1000, 'is_active' => true]);
        $this->item->modifiers()->attach($modifier->id);
        $this->expectException(OrderException::class);
        app(OrderService::class)->price($this->store, [$this->line($this->item, 1,
            ['modifiers' => array_fill(0, 2, ['modifier_option_id' => $option->id])])]);
    }

    public function test_line_discount_requires_permission(): void
    {
        $this->cashier->syncRoles([]);
        $this->cashier->givePermissionTo(['access_pos', 'create_order']);
        $this->openShift($this->cashier);
        $this->createOrder($this->cashier, [$this->line($this->item, 1, ['discount_amount' => 1000])])
            ->assertForbidden();
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_legacy_web_key_cannot_expose_another_cashiers_order(): void
    {
        $this->openShift($this->cashier);
        $this->openShift($this->manager);
        $key = ['idempotency_key' => 'shared-pos-test-key'];
        $id = $this->createOrder($this->cashier, [$this->line($this->item)], $key)->assertOk()->json('order.id');
        $this->createOrder($this->manager, [$this->line($this->item)], $key)->assertConflict();
        $this->createOrder($this->cashier, [$this->line($this->item)], $key)->assertOk()->assertJsonPath('order.id', $id);
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_sequence_uses_global_namespace_without_renumbering_legacy_orders(): void
    {
        $this->openShift($this->cashier);
        $first = $this->createOrder($this->cashier, [$this->line($this->item)])->assertOk()->json('order.order_number');
        $other = Store::create(['name' => 'Other store', 'slug' => 'phase8-seq-other']);
        $otherUser = \App\Models\User::factory()->create(['store_id' => $other->id]);
        $otherUser->assignRole('cashier');
        $otherProduct = Product::create(['store_id' => $other->id, 'name' => 'Other product', 'price' => 10000]);
        $this->openShift($otherUser);
        $second = $this->createOrder($otherUser, [$this->line($otherProduct)])->assertOk()->json('order.order_number');
        $this->assertNotSame($first, $second);
        $this->assertDatabaseHas('orders', ['order_number' => $first]);
        $this->assertDatabaseCount('pos_order_sequences', 1);
    }

    public function test_voucher_and_sequence_rollback_on_order_creation_failure(): void
    {
        $this->openShift($this->cashier);
        $voucher = $this->voucher(['usage_limit' => 1, 'usage_count' => 0]);
        \App\Models\Order::creating(fn () => throw new \RuntimeException('injected order write failure'));
        $this->createOrder($this->cashier, [$this->line($this->item)], ['discount_id' => $voucher->id])
            ->assertStatus(500);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('pos_order_sequences', 0);
        $this->assertEquals(0, $voucher->fresh()->usage_count);
    }

    public function test_closed_shift_cannot_create_order_through_shared_service(): void
    {
        $shift = $this->openShift($this->cashier);
        $shift->close(100000);
        try {
            app(OrderService::class)->create($this->cashier, $shift, [
                'items' => [$this->line($this->item)], 'order_type' => 'takeaway',
            ]);
            $this->fail('Closed shift accepted an order.');
        } catch (OrderException $e) {
            $this->assertSame(409, $e->status);
        }
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_web_key_binds_payload_and_replays_exact_intent(): void
    {
        $this->openShift($this->cashier);
        $key = ['idempotency_key' => 'phase9-bound-key'];
        $id = $this->createOrder($this->cashier, [$this->line($this->item, 2)], $key)->assertOk()->json('order.id');
        $this->createOrder($this->cashier, [$this->line($this->item, 2)], $key)->assertOk()->assertJsonPath('order.id', $id);
        $this->createOrder($this->cashier, [$this->line($this->item, 3)], $key)->assertConflict();
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseHas('pos_web_request_keys', ['request_key' => 'phase9-bound-key', 'order_id' => $id]);
    }

    public function test_legacy_order_without_fingerprint_is_not_recreated(): void
    {
        $this->openShift($this->cashier);
        $key = ['idempotency_key' => 'phase9-legacy-key'];
        $this->createOrder($this->cashier, [$this->line($this->item)], $key)->assertOk();
        \Illuminate\Support\Facades\DB::table('pos_web_request_keys')->delete();
        $this->createOrder($this->cashier, [$this->line($this->item)], $key)->assertConflict();
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('pos_web_request_keys', 0);
    }

    public function test_failed_web_order_does_not_leave_key_claim(): void
    {
        $this->openShift($this->cashier);
        \App\Models\Order::creating(fn () => throw new \RuntimeException('injected write failure'));
        $this->createOrder($this->cashier, [$this->line($this->item)], ['idempotency_key' => 'phase9-rollback'])
            ->assertStatus(500);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('pos_web_request_keys', 0);
        $this->assertDatabaseCount('pos_order_sequences', 0);
    }
}
