<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Discount;
use App\Models\Modifier;
use App\Models\ModifierOption;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\StockLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class PosFlowTest extends TestCase
{
    use PosFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    public function test_cannot_create_order_without_an_open_shift(): void
    {
        $this->createOrder($this->cashier, [$this->line($this->product('Es Teh Manis'))])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_prices_come_from_the_database_not_the_client(): void
    {
        $this->openShift($this->cashier);
        $nasi = $this->product('Nasi Goreng Special'); // 25.000

        $res = $this->createOrder($this->cashier, [
            $this->line($nasi, 2, ['unit_price' => 1]), // tampered price must be ignored
        ])->assertOk();

        $this->assertEquals(50000, $res->json('order.subtotal'));
        $this->assertEquals(50000, $res->json('order.total'));
        $this->assertEquals(25000, $res->json('order.items.0.unit_price'));
    }

    public function test_inclusive_tax_is_extracted_from_the_price_instead_of_added(): void
    {
        $this->configureStore(['tax_enabled' => true, 'tax_inclusive' => true], ['tax_rate' => 11]);
        $this->openShift($this->cashier);

        $res = $this->createOrder($this->cashier, [$this->line($this->product('Nasi Goreng Special'), 2)])->assertOk(); // 50.000

        // 50.000 already contains 11% → 50.000 − 50.000 / 1.11 = 4.955 (rounded)
        $this->assertEquals(50000, $res->json('order.subtotal'));
        $this->assertEquals(4955, $res->json('order.tax_amount'));
        $this->assertEquals(50000, $res->json('order.total'));
    }

    public function test_default_tax_in_settings_drives_the_store_rate_and_inclusive_flag(): void
    {
        $this->actingAs($this->owner)->post('/settings/tax', ['name' => 'PPN 12%', 'rate' => 12, 'type' => 'inclusive', 'is_default' => true])->assertRedirect();

        $store = $this->store->fresh();
        $this->assertEquals(12.0, (float) $store->tax_rate);
        $this->assertTrue((bool) $store->settings['tax_inclusive']);

        $this->actingAs($this->owner)->post('/settings/tax', ['name' => 'PPN 10%', 'rate' => 10, 'type' => 'exclusive', 'is_default' => true])->assertRedirect();
        $store = $this->store->fresh();
        $this->assertEquals(10.0, (float) $store->tax_rate);
        $this->assertFalse((bool) $store->settings['tax_inclusive']);
    }

    public function test_tax_and_service_charge_apply_after_discount_and_round_to_rupiah(): void
    {
        $this->configureStore(
            ['tax_enabled' => true, 'service_charge_enabled' => true, 'service_charge_percentage' => 5],
            ['tax_rate' => 11],
        );
        $this->openShift($this->cashier);
        $voucher = $this->voucher(['type' => 'fixed', 'value' => 10000]);

        $res = $this->createOrder($this->cashier, [
            $this->line($this->product('Nasi Goreng Special'), 2), // 50.000
        ], ['discount_id' => $voucher->id])->assertOk();

        // after discount = 40.000 → service 5% = 2.000, tax 11% = 4.400 → 46.400
        $this->assertEquals(50000, $res->json('order.subtotal'));
        $this->assertEquals(10000, $res->json('order.discount_amount'));
        $this->assertEquals(2000, $res->json('order.service_charge'));
        $this->assertEquals(4400, $res->json('order.tax_amount'));
        $this->assertEquals(46400, $res->json('order.total'));
    }

    public function test_percentage_voucher_respects_max_discount_and_fixed_never_exceeds_subtotal(): void
    {
        $this->openShift($this->cashier);
        $nasi = $this->product('Nasi Goreng Special');

        $capped = $this->voucher(['type' => 'percentage', 'value' => 50, 'max_discount' => 5000]);
        $res = $this->createOrder($this->cashier, [$this->line($nasi, 2)], ['discount_id' => $capped->id])->assertOk();
        $this->assertEquals(5000, $res->json('order.discount_amount'));

        $big = $this->voucher(['type' => 'fixed', 'value' => 999999]);
        $res = $this->createOrder($this->cashier, [$this->line($this->product('Es Teh Manis'))], ['discount_id' => $big->id])->assertOk();
        $this->assertEquals(5000, $res->json('order.discount_amount'));
        $this->assertEquals(0, $res->json('order.total'));
    }

    public function test_voucher_date_range_is_inclusive_on_both_ends(): void
    {
        $this->openShift($this->cashier);
        $item = [$this->line($this->product('Es Teh Manis'))];

        $startsToday = $this->voucher(['start_date' => today(), 'end_date' => today()]);
        $this->createOrder($this->cashier, $item, ['discount_id' => $startsToday->id])->assertOk();

        $expired = $this->voucher(['end_date' => today()->subDay()]);
        $this->createOrder($this->cashier, $item, ['discount_id' => $expired->id])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Voucher sudah kadaluarsa.']);

        $future = $this->voucher(['start_date' => today()->addDay()]);
        $this->createOrder($this->cashier, $item, ['discount_id' => $future->id])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Voucher belum aktif.']);
    }

    public function test_voucher_minimum_order_and_usage_limit_are_enforced(): void
    {
        $this->openShift($this->cashier);
        $item = [$this->line($this->product('Es Teh Manis'))]; // 5.000

        $min = $this->voucher(['min_order' => 100000]);
        $this->createOrder($this->cashier, $item, ['discount_id' => $min->id])->assertStatus(422);

        $limited = $this->voucher(['usage_limit' => 1, 'usage_count' => 1]);
        $this->createOrder($this->cashier, $item, ['discount_id' => $limited->id])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Voucher sudah mencapai batas penggunaan.']);
    }

    public function test_an_unknown_voucher_cannot_be_replaced_by_a_client_side_amount(): void
    {
        $this->openShift($this->cashier);

        $this->createOrder($this->cashier, [$this->line($this->product('Es Teh Manis'))], [
            'discount_id' => 999999,
            'discount_amount' => 5000,
        ])->assertStatus(422);
    }

    public function test_stock_is_checked_across_lines_of_the_same_product(): void
    {
        $this->openShift($this->cashier);
        $teh = $this->product('Es Teh Manis');
        $teh->update(['stock_quantity' => 3]);

        // 2 + 2 > 3 even though each line alone would fit
        $this->createOrder($this->cashier, [$this->line($teh, 2), $this->line($teh, 2, ['notes' => 'tanpa es'])])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_modifier_prices_come_from_the_database_and_required_modifiers_are_enforced(): void
    {
        $this->openShift($this->cashier);
        $nasi = $this->product('Nasi Goreng Special');

        $topping = Modifier::where('name', 'Extra Topping')->firstOrFail();
        $telur = ModifierOption::where('modifier_id', $topping->id)->where('name', 'Extra Telur')->firstOrFail(); // 5.000
        $nasi->modifiers()->attach($topping->id);

        $res = $this->createOrder($this->cashier, [
            $this->line($nasi, 2, ['modifiers' => [['modifier_option_id' => $telur->id, 'price' => 0, 'name' => 'x']]]),
        ])->assertOk();

        // (25.000 + 5.000) × 2
        $this->assertEquals(60000, $res->json('order.subtotal'));
        $this->assertEquals(60000, $res->json('order.items.0.subtotal'));

        $topping->update(['is_required' => true]);
        $this->createOrder($this->cashier, [$this->line($nasi)])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Pilih opsi "Extra Topping" untuk Nasi Goreng Special.']);
    }

    public function test_order_creation_is_idempotent(): void
    {
        $this->openShift($this->cashier);
        $items = [$this->line($this->product('Es Teh Manis'))];

        $a = $this->createOrder($this->cashier, $items, ['idempotency_key' => 'abc-123'])->assertOk()->json('order.id');
        $b = $this->createOrder($this->cashier, $items, ['idempotency_key' => 'abc-123'])->assertOk()->json('order.id');

        $this->assertSame($a, $b);
        $this->assertSame(1, Order::count());
    }

    public function test_cash_payment_records_net_amount_and_change_and_deducts_stock_once(): void
    {
        $this->openShift($this->cashier);
        $teh = $this->product('Es Teh Manis');
        $before = $teh->stock_quantity;

        $created = $this->createOrder($this->cashier, [$this->line($teh, 4)])->assertOk(); // 20.000
        $orderId = $created->json('order.id');

        // Creating does not touch stock
        $this->assertSame($before, $teh->fresh()->stock_quantity);

        $this->payOrder($this->cashier, $orderId, [['payment_method' => 'cash', 'amount' => 50000]])->assertOk();

        $order = Order::with('payments')->find($orderId);
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('completed', $order->status);
        $this->assertEquals(30000, $order->change_amount);
        $this->assertEquals(50000, $order->paid_amount);
        $this->assertEquals(20000, $order->payments->first()->amount);          // net of change
        $this->assertEquals(50000, $order->payments->first()->tendered_amount); // what the customer handed over

        $this->assertSame($before - 4, $teh->fresh()->stock_quantity);
        $this->assertSame(1, StockLedger::where('product_id', $teh->id)->where('type', 'sale')->count());

        // Paying again is rejected and does not double-deduct
        $this->payOrder($this->cashier, $orderId, [['payment_method' => 'cash', 'amount' => 50000]])->assertStatus(422);
        $this->assertSame($before - 4, $teh->fresh()->stock_quantity);
    }

    public function test_underpayment_is_rejected(): void
    {
        $this->openShift($this->cashier);
        $orderId = $this->createOrder($this->cashier, [$this->line($this->product('Nasi Goreng Special'))])->json('order.id');

        $this->payOrder($this->cashier, $orderId, [['payment_method' => 'cash', 'amount' => 10000]])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Pembayaran kurang Rp 15.000.']);

        $this->assertSame('unpaid', Order::find($orderId)->payment_status);
    }

    public function test_split_payment_with_non_cash_part_and_cash_remainder(): void
    {
        $this->openShift($this->cashier);
        $orderId = $this->createOrder($this->cashier, [$this->line($this->product('Nasi Goreng Special'), 2)])->json('order.id'); // 50.000

        $this->payOrder($this->cashier, $orderId, [
            ['payment_method' => 'qris', 'amount' => 30000],
            ['payment_method' => 'cash', 'amount' => 50000],
        ])->assertOk();

        $order = Order::with('payments')->find($orderId);
        $this->assertEquals(30000, $order->payments->firstWhere('payment_method', 'qris')->amount);
        $this->assertEquals(20000, $order->payments->firstWhere('payment_method', 'cash')->amount);
        $this->assertEquals(30000, $order->change_amount);
    }

    public function test_non_cash_cannot_exceed_the_bill(): void
    {
        $this->openShift($this->cashier);
        $orderId = $this->createOrder($this->cashier, [$this->line($this->product('Es Teh Manis'))])->json('order.id'); // 5.000

        $this->payOrder($this->cashier, $orderId, [['payment_method' => 'card', 'amount' => 9000]])->assertStatus(422);
    }

    public function test_kitchen_flow_defers_completion_and_customer_credit_until_served(): void
    {
        $this->configureStore(['kitchen_display_enabled' => true]);
        $this->openShift($this->cashier);
        $customer = Customer::where('store_id', $this->store->id)->first();

        $orderId = $this->sale($this->cashier, [$this->line($this->product('Nasi Goreng Special'), 2)], [
            'order_type' => 'dine_in',
            'customer_id' => $customer->id,
        ]);

        $order = Order::find($orderId);
        $this->assertSame('processing', $order->status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame(0, $customer->fresh()->total_transactions);

        // Kitchen: ready → completed
        $this->actingAs($this->cashier)->post("/kitchen/{$orderId}/status", ['status' => 'ready'])->assertRedirect();
        $this->assertSame('ready', $order->fresh()->status);

        $this->actingAs($this->cashier)->post("/kitchen/{$orderId}/status", ['status' => 'completed'])->assertRedirect();
        $order->refresh();
        $this->assertSame('completed', $order->status);
        $this->assertNotNull($order->completed_at);

        $customer->refresh();
        $this->assertSame(1, $customer->total_transactions);
        $this->assertEquals(50000, $customer->total_spent);
        $this->assertSame(50, $customer->loyalty_points); // 1 point per Rp 1.000

        // Completing again changes nothing
        $this->actingAs($this->cashier)->post("/kitchen/{$orderId}/status", ['status' => 'completed']);
        $this->assertSame(1, $customer->fresh()->total_transactions);
    }

    public function test_kitchen_cannot_complete_an_unpaid_order(): void
    {
        $this->openShift($this->cashier);
        $orderId = $this->createOrder($this->cashier, [$this->line($this->product('Es Teh Manis'))])->json('order.id');

        $this->actingAs($this->cashier)->post("/kitchen/{$orderId}/status", ['status' => 'completed'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('pending', Order::find($orderId)->status);
    }

    public function test_kitchen_item_done_moves_the_order_to_ready_when_all_items_are_done(): void
    {
        $this->configureStore(['kitchen_display_enabled' => true]);
        $this->openShift($this->cashier);
        $orderId = $this->sale($this->cashier, [
            $this->line($this->product('Nasi Goreng Special')),
            $this->line($this->product('Es Teh Manis')),
        ], ['order_type' => 'dine_in']);

        $items = Order::find($orderId)->items;

        $this->actingAs($this->cashier)->post("/kitchen/{$orderId}/items/{$items[0]->id}/done")->assertRedirect();
        $this->assertSame('processing', Order::find($orderId)->status);

        $this->actingAs($this->cashier)->post("/kitchen/{$orderId}/items/{$items[1]->id}/done")->assertRedirect();
        $this->assertSame('ready', Order::find($orderId)->status);
    }

    public function test_cancelling_an_unpaid_order_releases_the_voucher_usage(): void
    {
        $this->openShift($this->cashier);
        $voucher = $this->voucher();

        $orderId = $this->createOrder($this->cashier, [$this->line($this->product('Nasi Goreng Special'))], ['discount_id' => $voucher->id])->json('order.id');
        $this->assertSame(1, $voucher->fresh()->usage_count);

        $this->actingAs($this->cashier)->postJson("/pos/orders/{$orderId}/cancel")->assertOk();

        $this->assertSame(0, $voucher->fresh()->usage_count);
        $this->assertSame('cancelled', Order::find($orderId)->status);
    }

    public function test_voiding_a_paid_order_needs_permission_and_restores_stock(): void
    {
        $this->configureStore(['kitchen_display_enabled' => true]);
        $this->openShift($this->cashier);
        $teh = $this->product('Es Teh Manis');
        $before = $teh->stock_quantity;

        $orderId = $this->sale($this->cashier, [$this->line($teh, 3)], ['order_type' => 'dine_in']);
        $this->assertSame($before - 3, $teh->fresh()->stock_quantity);

        // Cashier has no void_order permission
        $this->actingAs($this->cashier)->postJson("/pos/orders/{$orderId}/cancel")->assertStatus(403);

        $this->actingAs($this->manager)->postJson("/pos/orders/{$orderId}/cancel", ['reason' => 'Salah pesan'])->assertOk();

        $order = Order::find($orderId);
        $this->assertSame('cancelled', $order->status);
        $this->assertSame('refunded', $order->payment_status);
        $this->assertSame($before, $teh->fresh()->stock_quantity);
        $this->assertSame(1, Refund::where('order_id', $orderId)->count());
    }

    public function test_refunding_a_completed_order_reverses_stock_customer_stats_and_points(): void
    {
        $this->openShift($this->cashier);
        $customer = Customer::where('store_id', $this->store->id)->first();
        $nasi = $this->product('Nasi Goreng Special');
        $before = $nasi->stock_quantity;

        $orderId = $this->sale($this->cashier, [$this->line($nasi, 2)], ['customer_id' => $customer->id]);
        $this->assertSame(50, $customer->fresh()->loyalty_points);

        // Cashier can't refund; manager can
        $this->actingAs($this->cashier)->postJson("/pos/orders/{$orderId}/refund", ['reason' => 'x'])->assertStatus(403);
        $this->actingAs($this->manager)->postJson("/pos/orders/{$orderId}/refund", ['reason' => 'Makanan dingin'])->assertOk();

        $order = Order::find($orderId);
        $this->assertSame('refunded', $order->payment_status);
        $this->assertSame('cancelled', $order->status);
        $this->assertSame($before, $nasi->fresh()->stock_quantity);

        $customer->refresh();
        $this->assertSame(0, $customer->total_transactions);
        $this->assertEquals(0, $customer->total_spent);
        $this->assertSame(0, $customer->loyalty_points);

        // Refunded sale is no longer revenue
        $this->assertSame(0, Order::revenue()->count());
    }

    public function test_crossing_the_low_stock_threshold_raises_a_notification_once(): void
    {
        $this->openShift($this->cashier);
        $teh = $this->product('Es Teh Manis');
        $teh->update(['stock_quantity' => 12, 'low_stock_threshold' => 10]);

        $this->sale($this->cashier, [$this->line($teh, 3)]); // 12 → 9 (crosses)
        $this->assertSame(1, Notification::where('type', 'stock')->count());

        $this->sale($this->cashier, [$this->line($teh, 1)]); // 9 → 8 (already low)
        $this->assertSame(1, Notification::where('type', 'stock')->count());
    }

    public function test_orders_of_another_store_are_not_accessible(): void
    {
        $this->openShift($this->cashier);
        $orderId = $this->sale($this->cashier, [$this->line($this->product('Es Teh Manis'))]);

        $otherStore = \App\Models\Store::create(['name' => 'Toko Lain', 'slug' => 'toko-lain', 'settings' => []]);
        $stranger = \App\Models\User::factory()->create(['store_id' => $otherStore->id]);
        $stranger->assignRole('cashier');

        $this->actingAs($stranger)->getJson("/pos/orders/{$orderId}")->assertStatus(404);
        $this->actingAs($stranger)->postJson("/pos/orders/{$orderId}/cancel")->assertStatus(404);
        // The global store scope hides the row during route-model binding, so it answers 404
        // instead of 403: another store's order must not even reveal that it exists.
        $this->actingAs($stranger)->get("/orders/{$orderId}")->assertStatus(404);
    }

    public function test_payments_total_matches_paid_revenue(): void
    {
        $this->openShift($this->cashier);
        $this->sale($this->cashier, [$this->line($this->product('Nasi Goreng Special'))], [], 'cash', 100000);
        $this->sale($this->cashier, [$this->line($this->product('Es Teh Manis'), 2)], [], 'qris');

        $this->assertEquals(35000, Payment::sum('amount'));
        $this->assertEquals(35000, Order::revenue()->sum('total'));
        $this->assertInstanceOf(Discount::class, $this->voucher());
    }

    public function test_redeemed_points_become_a_real_discount_on_the_bill(): void
    {
        $this->configureStore(['loyalty_point_value' => 100]); // 1 poin = Rp 100
        $this->openShift($this->cashier);
        $customer = Customer::where('store_id', $this->store->id)->first();
        $customer->update(['loyalty_points' => 150]);

        $res = $this->createOrder($this->cashier, [$this->line($this->product('Nasi Goreng Special'))], [
            'customer_id' => $customer->id,
            'loyalty_points' => 100,
        ])->assertOk();

        $this->assertEquals(25000, $res->json('order.subtotal'));
        $this->assertEquals(10000, $res->json('order.loyalty_discount'));
        $this->assertEquals(100, $res->json('order.loyalty_points_used'));
        $this->assertEquals(15000, $res->json('order.total'));
        $this->assertSame(50, $customer->fresh()->loyalty_points); // 150 − 100
    }

    public function test_only_the_points_needed_to_cover_the_bill_are_spent(): void
    {
        $this->configureStore(['loyalty_point_value' => 100]);
        $this->openShift($this->cashier);
        $customer = Customer::where('store_id', $this->store->id)->first();
        $customer->update(['loyalty_points' => 500]);

        $res = $this->createOrder($this->cashier, [$this->line($this->product('Nasi Goreng Special'))], [
            'customer_id' => $customer->id,
            'loyalty_points' => 500,
        ])->assertOk();

        // 25.000 bill / 100 per point = 250 points; the other 250 stay with the customer
        $this->assertEquals(250, $res->json('order.loyalty_points_used'));
        $this->assertEquals(25000, $res->json('order.loyalty_discount'));
        $this->assertEquals(0, $res->json('order.total'));
        $this->assertSame(250, $customer->fresh()->loyalty_points);
    }

    public function test_spending_more_points_than_the_customer_has_is_rejected(): void
    {
        $this->configureStore(['loyalty_point_value' => 100]);
        $this->openShift($this->cashier);
        $customer = Customer::where('store_id', $this->store->id)->first();
        $customer->update(['loyalty_points' => 10]);

        $this->createOrder($this->cashier, [$this->line($this->product('Nasi Goreng Special'))], [
            'customer_id' => $customer->id,
            'loyalty_points' => 50,
        ])->assertStatus(422);

        $this->assertSame(10, $customer->fresh()->loyalty_points);
        $this->assertSame(0, Order::count());
    }

    public function test_points_come_back_when_the_order_is_cancelled_or_refunded(): void
    {
        $this->configureStore(['loyalty_point_value' => 100]);
        $this->openShift($this->cashier);
        $customer = Customer::where('store_id', $this->store->id)->first();
        $customer->update(['loyalty_points' => 200]);

        $cancelled = $this->createOrder($this->cashier, [$this->line($this->product('Nasi Goreng Special'))], [
            'customer_id' => $customer->id,
            'loyalty_points' => 100,
        ])->assertOk()->json('order.id');
        $this->assertSame(100, $customer->fresh()->loyalty_points);

        $this->actingAs($this->manager)->postJson("/pos/orders/{$cancelled}/cancel")->assertOk();
        $this->assertSame(200, $customer->fresh()->loyalty_points);

        $refunded = $this->sale($this->cashier, [$this->line($this->product('Nasi Goreng Special'))], [
            'customer_id' => $customer->id,
            'loyalty_points' => 100,
        ]);
        // 15.000 paid → 15 points earned (1 per 1.000), so 200 − 100 + 15 = 115 before the refund
        $this->assertSame(115, $customer->fresh()->loyalty_points);

        $this->actingAs($this->manager)->postJson("/pos/orders/{$refunded}/refund", ['reason' => 'Salah input'])->assertOk();

        // points spent (100) come back and points earned (15) are reversed → 200
        $this->assertSame(200, $customer->fresh()->loyalty_points);
    }

    public function test_the_same_order_cannot_be_paid_twice(): void
    {
        $this->openShift($this->cashier);
        $product = $this->product('Nasi Goreng Special');
        $stockBefore = $product->stock_quantity;

        $created = $this->createOrder($this->cashier, [$this->line($product)])->assertOk();
        $orderId = $created->json('order.id');
        $total = $created->json('order.total');

        $this->payOrder($this->cashier, $orderId, [['payment_method' => 'cash', 'amount' => $total]])->assertOk();

        // A double tap on "Bayar", a retried request or two cashiers racing must not charge twice.
        $this->payOrder($this->cashier, $orderId, [['payment_method' => 'cash', 'amount' => $total]])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertSame(1, Payment::where('order_id', $orderId)->count());
        $this->assertSame($stockBefore - 1, $product->fresh()->stock_quantity);
        $this->assertEquals($total, Order::find($orderId)->paid_amount);
    }
}
