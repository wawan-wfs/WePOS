<?php

namespace Tests\Feature;

use App\Models\Discount;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class Phase6PromoKdsQrisTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    public function test_happy_hour_auto_apply_only_applies_inside_window(): void
    {
        $this->openShift($this->cashier);
        $nasi = $this->product('Nasi Goreng Special');

        $this->travelTo(Carbon::create(2026, 12, 6, 15, 0, 0)); // Sunday 15:00

        Discount::create([
            'store_id' => $this->store->id,
            'name' => 'Happy Hour 20%',
            'code' => 'HH20',
            'type' => 'percentage',
            'rule_type' => 'auto_time',
            'auto_apply' => true,
            'value' => 20,
            'min_order' => 0,
            'schedule_days' => [0, 6], // Sun, Sat
            'start_time' => '14:00',
            'end_time' => '17:00',
            'is_active' => true,
        ]);

        // Inside 14:00-17:00 -> 20% auto-applied
        $inside = $this->createOrder($this->cashier, [$this->line($nasi, 2)])->assertOk();
        $expectedSubtotal = (float) $nasi->price * 2;
        $this->assertSame(round($expectedSubtotal * 0.2), (float) $inside->json('order.discount_amount'));
        $this->assertSame(round($expectedSubtotal * 0.8), (float) $inside->json('order.total'));

        // Outside window (19:00) -> 0 discount
        $this->travelTo(Carbon::create(2026, 12, 6, 19, 0, 0));
        $outside = $this->createOrder($this->cashier, [$this->line($nasi, 2)])->assertOk();
        $this->assertSame(0.0, (float) $outside->json('order.discount_amount'));
        $this->assertSame($expectedSubtotal, (float) $outside->json('order.total'));
    }

    public function test_bogo_auto_apply_discounts_cheapest_eligible_unit(): void
    {
        $this->openShift($this->cashier);
        $kopi = $this->product('Kopi Susu');
        $esTeh = $this->product('Es Teh Manis');

        Discount::create([
            'store_id' => $this->store->id,
            'name' => 'Beli 2 Gratis 1 Minuman',
            'code' => 'B2G1MINUM',
            'type' => 'percentage',
            'rule_type' => 'bogo',
            'auto_apply' => true,
            'value' => 0,
            'min_order' => 0,
            'buy_qty' => 2,
            'get_qty' => 1,
            'target_category_ids' => [$kopi->category_id],
            'is_active' => true,
        ]);

        // 2x Kopi Susu + 1x Es Teh Manis -> cheapest unit (Es Teh Manis) is free!
        $res = $this->createOrder($this->cashier, [
            $this->line($kopi, 2),
            $this->line($esTeh, 1),
        ])->assertOk();

        $this->assertSame((float) $esTeh->price, (float) $res->json('order.discount_amount'));
        $this->assertSame((float) $kopi->price * 2, (float) $res->json('order.total'));
    }

    public function test_kds_station_routing_snapshots_onto_order_items(): void
    {
        $this->configureStore(['kitchen_display_enabled' => true, 'kds_sla_minutes' => 12]);
        $this->openShift($this->cashier);

        $kopi = $this->product('Kopi Susu');
        $nasi = $this->product('Nasi Goreng Special');

        $this->actingAs($this->owner)->put("/products/{$kopi->id}", [
            'name' => $kopi->name,
            'category_id' => $kopi->category_id,
            'price' => $kopi->price,
            'unit' => $kopi->unit,
            'kitchen_station' => 'bar',
            'is_active' => true,
        ])->assertRedirect(route('products.index'));

        $orderId = $this->sale($this->cashier, [
            $this->line($kopi, 1),
            $this->line($nasi, 1),
        ]);

        $order = Order::with('items')->findOrFail($orderId);
        $this->assertSame('bar', $order->items->firstWhere('product_id', $kopi->id)->kitchen_station);
        $this->assertSame('kitchen', $order->items->firstWhere('product_id', $nasi->id)->kitchen_station);

        $this->actingAs($this->owner)->get('/kitchen')->assertOk();
    }

    public function test_dynamic_qris_generation_webhook_signature_and_idempotent_settlement(): void
    {
        $this->configureStore([
            'qris_provider' => 'midtrans',
            'qris_webhook_secret' => 'super-secret-key',
        ]);
        $this->openShift($this->cashier);

        $nasi = $this->product('Nasi Goreng Special');
        $startStock = (int) $nasi->stock_quantity;

        $created = $this->createOrder($this->cashier, [$this->line($nasi, 2)])->assertOk();
        $orderId = $created->json('order.id');

        // 1. Generate dynamic QRIS from Web POS
        $qrisRes = $this->actingAs($this->cashier)
            ->postJson("/pos/orders/{$orderId}/qris")
            ->assertOk()
            ->assertJsonPath('transaction.provider', 'midtrans')
            ->assertJsonPath('transaction.status', 'pending');

        $externalId = $qrisRes->json('transaction.external_id');
        $this->assertNotEmpty($qrisRes->json('transaction.qr_string'));

        $payload = json_encode([
            'external_id' => $externalId,
            'transaction_status' => 'settlement',
        ]);

        // 2. Reject invalid HMAC signature
        $this->call('POST', '/api/webhooks/qris/midtrans', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEPOS_SIGNATURE' => 'invalid-signature',
        ], $payload)->assertStatus(401);

        // 3. Accept valid HMAC signature and settle order + deduct stock
        $validSig = hash_hmac('sha256', $payload, 'super-secret-key');
        $this->call('POST', '/api/webhooks/qris/midtrans', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEPOS_SIGNATURE' => $validSig,
        ], $payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.replayed', false);

        $order = Order::findOrFail($orderId);
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('completed', $order->status);
        $this->assertSame($startStock - 2, (int) $nasi->fresh()->stock_quantity);

        // 4. Replay webhook idempotently without deducting stock twice
        $this->call('POST', '/api/webhooks/qris/midtrans', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEPOS_SIGNATURE' => $validSig,
        ], $payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.replayed', true);

        $this->assertSame($startStock - 2, (int) $nasi->fresh()->stock_quantity);
        $this->assertSame(1, PaymentTransaction::where('order_id', $orderId)->where('status', 'paid')->count());
    }

    public function test_mobile_qris_endpoints_generate_and_poll_status(): void
    {
        $this->openShift($this->cashier);
        $nasi = $this->product('Nasi Goreng Special');
        $created = $this->createOrder($this->cashier, [$this->line($nasi, 1)])->assertOk();
        $orderId = $created->json('order.id');

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $this->cashier->email,
            'password' => 'password',
        ])->assertOk()->json('token');

        $this->postJson("/api/v1/orders/{$orderId}/qris", [], [
            'Authorization' => 'Bearer '.$token,
        ])->assertOk()->assertJsonPath('data.status', 'pending');

        $this->getJson("/api/v1/orders/{$orderId}/qris/status", [
            'Authorization' => 'Bearer '.$token,
        ])->assertOk()->assertJsonPath('payment_status', 'unpaid');
    }
}
