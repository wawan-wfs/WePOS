<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Discount;
use App\Models\Modifier;
use App\Models\ModifierOption;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderItemModifier;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\RefundRequest;
use App\Models\StockLedger;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class Phase0IntegrityTest extends TestCase
{
    use PosFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    public function test_deleting_employee_soft_deletes_and_preserves_orders_and_shifts(): void
    {
        $shift = $this->openShift($this->cashier, 50000);
        $orderId = $this->sale($this->cashier, [$this->line($this->product('Es Teh Manis'), 2)]);

        $this->actingAs($this->owner)
            ->delete("/employees/{$this->cashier->id}")
            ->assertRedirect(route('employees.index'));

        $this->assertSoftDeleted('users', ['id' => $this->cashier->id]);
        $this->assertDatabaseHas('orders', ['id' => $orderId, 'user_id' => $this->cashier->id]);
        $this->assertDatabaseHas('shifts', ['id' => $shift->id, 'user_id' => $this->cashier->id]);
    }

    public function test_creating_product_with_initial_stock_does_not_double_count(): void
    {
        $this->actingAs($this->owner)->post('/products', [
            'name' => 'Kopi Tubruk',
            'price' => 15000,
            'unit' => 'gelas',
            'track_stock' => true,
            'stock_quantity' => 50,
            'low_stock_threshold' => 5,
            'is_active' => true,
        ])->assertRedirect(route('products.index'));

        $product = Product::where('store_id', $this->store->id)
            ->where('name', 'Kopi Tubruk')
            ->firstOrFail();

        $this->assertSame(50, $product->stock_quantity);
        $this->assertDatabaseHas('stock_ledgers', [
            'product_id' => $product->id,
            'type' => 'in',
            'quantity' => 50,
            'quantity_before' => 0,
            'quantity_after' => 50,
        ]);
    }

    public function test_item_level_discount_requires_apply_discount_and_cashier_cannot_crud_vouchers(): void
    {
        $cashierRole = Role::findByName('cashier', 'web');
        $cashierRole->revokePermissionTo('apply_discount');
        $this->cashier->unsetRelation('roles')->unsetRelation('permissions');

        $this->openShift($this->cashier);
        $nasi = $this->product('Nasi Goreng Special'); // 25.000

        $res = $this->createOrder($this->cashier, [
            $this->line($nasi, 1, ['discount_amount' => 25000]),
        ])->assertOk();

        $this->assertEquals(25000, $res->json('order.total'));
        $this->assertEquals(0, $res->json('order.items.0.discount_amount'));

        // Even with apply_discount, cashier cannot create/edit/delete store vouchers
        $cashierRole->givePermissionTo('apply_discount');
        $this->cashier->unsetRelation('roles')->unsetRelation('permissions');

        $this->actingAs($this->cashier)->get('/discounts')->assertForbidden();
        $this->actingAs($this->cashier)->post('/discounts', [
            'name' => 'Promo Gelap',
            'code' => 'GELAP99',
            'type' => 'percentage',
            'value' => 99,
        ])->assertForbidden();

        $voucher = $this->voucher(['code' => 'KASIR10']);
        $this->actingAs($this->cashier)
            ->postJson('/discounts/validate', ['code' => 'KASIR10', 'subtotal' => 50000])
            ->assertOk();

        // Manager has manage_discounts
        $this->actingAs($this->manager)->get('/discounts')->assertOk();
        $this->assertDatabaseHas('discounts', ['id' => $voucher->id]);
    }

    public function test_deleting_supplier_and_modifier_options_preserves_historical_records(): void
    {
        $supplier = Supplier::create([
            'store_id' => $this->store->id,
            'name' => 'PT Kopi Jaya',
            'contact_person' => 'Adi',
            'phone' => '08123456',
            'status' => 'active',
        ]);

        $po = PurchaseOrder::create([
            'store_id' => $this->store->id,
            'supplier_id' => $supplier->id,
            'user_id' => $this->owner->id,
            'po_number' => 'PO-TEST-001',
            'status' => 'received',
            'total' => 100000,
        ]);

        $this->actingAs($this->owner)->delete("/suppliers/{$supplier->id}")->assertRedirect();
        $this->assertSoftDeleted('suppliers', ['id' => $supplier->id]);
        $this->assertDatabaseHas('purchase_orders', ['id' => $po->id]);

        $this->openShift($this->cashier);
        $nasi = $this->product('Nasi Goreng Special');
        $modifier = Modifier::where('store_id', $this->store->id)->firstOrFail();
        $option = ModifierOption::where('modifier_id', $modifier->id)->firstOrFail();
        $nasi->modifiers()->syncWithoutDetaching([$modifier->id]);

        $orderId = $this->sale($this->cashier, [
            $this->line($nasi, 1, ['modifiers' => [['modifier_option_id' => $option->id]]]),
        ]);

        $this->actingAs($this->owner)->delete("/modifiers/{$modifier->id}")->assertRedirect();

        $itemMod = OrderItemModifier::whereHas('orderItem', fn ($q) => $q->where('order_id', $orderId))->first();
        $this->assertNotNull($itemMod);
        $this->assertNull($itemMod->modifier_option_id);
        $this->assertNotEmpty($itemMod->name);
    }

    public function test_loyalty_points_never_produce_negative_total_and_zero_order_can_be_paid(): void
    {
        $this->configureStore(['loyalty_point_value' => 1000, 'tax_enabled' => true], ['tax_rate' => 10]);
        $this->openShift($this->cashier);

        $customer = Customer::where('store_id', $this->store->id)->firstOrFail();
        $customer->update(['loyalty_points' => 50]);

        $teh = $this->product('Es Teh Manis'); // 5.000
        $voucher = $this->voucher(['type' => 'fixed', 'value' => 3500]); // leaves 1.500

        $res = $this->createOrder($this->cashier, [$this->line($teh, 1)], [
            'customer_id' => $customer->id,
            'discount_id' => $voucher->id,
            'loyalty_points' => 10,
        ])->assertOk();

        // 1.500 remaining at 1.000/point uses 1 point (=1.000), leaving 500 -> never negative!
        $this->assertSame(1, $res->json('order.loyalty_points_used'));
        $this->assertGreaterThanOrEqual(0, (float) $res->json('order.total'));
        $this->assertGreaterThanOrEqual(0, (float) $res->json('order.tax_amount'));

        // Zero-total order via 100% discount must be payable
        $freeVoucher = $this->voucher(['type' => 'percentage', 'value' => 100]);
        $zeroOrder = $this->createOrder($this->cashier, [$this->line($teh, 1)], [
            'discount_id' => $freeVoucher->id,
        ])->assertOk();

        $this->assertEquals(0, (float) $zeroOrder->json('order.total'));

        $this->payOrder($this->cashier, $zeroOrder->json('order.id'), [])
            ->assertOk()
            ->assertJsonPath('order.payment_status', 'paid')
            ->assertJsonPath('order.status', 'completed');
    }

    public function test_soft_deleted_orders_are_excluded_from_reports_and_dashboard_item_totals(): void
    {
        $this->openShift($this->cashier);
        $nasi = $this->product('Nasi Goreng Special');
        $orderId = $this->sale($this->cashier, [$this->line($nasi, 3)]);
        Order::findOrFail($orderId)->delete();

        $this->actingAs($this->owner)->get('/reports?period=month')
            ->assertInertia(fn ($page) => $page
                ->where('stats.items_sold', 0)
                ->where('topProducts', []));

        $this->actingAs($this->owner)->get('/dashboard')
            ->assertInertia(fn ($page) => $page->where('top_products', []));
    }

    public function test_mobile_refund_filter_attempts_count_and_manual_discount_work_correctly(): void
    {
        $this->openShift($this->owner);
        $product = $this->product('Nasi Goreng Special'); // 25.000
        $ownerToken = $this->postJson('/api/v1/auth/login', [
            'email' => $this->owner->email,
            'password' => 'password',
        ])->assertOk()->json('token');

        // Owner manual discount works under auth:mobile guard
        $checkout = $this->withHeader('Authorization', 'Bearer '.$ownerToken)
            ->postJson('/api/v1/orders/checkout', [
                'idempotency_key' => 'owner-disc-0001',
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
                'order_type' => 'takeaway',
                'discount_amount' => 5000,
                'payments' => [['payment_method' => 'cash', 'amount' => 20000]],
            ])->assertCreated();

        $this->assertEquals(20000, $checkout->json('data.total'));
        $orderId = $checkout->json('data.id');

        $this->withHeader('Authorization', 'Bearer '.$ownerToken)
            ->postJson("/api/v1/orders/{$orderId}/refund", [
                'idempotency_key' => 'm-ref-first-0001',
                'reason' => 'Uji refund pertama',
            ])->assertOk();

        $req = RefundRequest::where('idempotency_key', 'm-ref-first-0001')->firstOrFail();
        $this->assertSame(1, (int) $req->attempts);

        // GET /api/v1/orders?status=refunded returns the refunded order
        $this->withHeader('Authorization', 'Bearer '.$ownerToken)
            ->getJson('/api/v1/orders?status=refunded')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $orderId);
    }

    public function test_notifications_delete_restricted_finance_sees_shifts_and_export_sanitizes_filename(): void
    {
        $notif = Notification::create([
            'store_id' => $this->store->id,
            'type' => 'shift',
            'title' => 'Selisih kas kurang',
            'message' => 'Shift #1 selisih -5000',
        ]);

        $this->actingAs($this->cashier)->delete("/notifications/{$notif->id}")->assertForbidden();
        $this->actingAs($this->cashier)->delete('/notifications/read')->assertForbidden();
        $this->assertDatabaseHas('notifications', ['id' => $notif->id]);

        $finance = User::factory()->create(['store_id' => $this->store->id, 'is_active' => true]);
        $finance->assignRole('finance');
        $shift = $this->openShift($this->cashier);
        $this->actingAs($finance)->get("/shifts/{$shift->id}")->assertOk();

        $export = $this->actingAs($this->owner)->get('/export/expenses?from='.urlencode("2026-01-01\r\nX-Bad:1").'&to=2026-01-31');
        $export->assertOk();
        $this->assertStringNotContainsString("\r", (string) $export->headers->get('Content-Disposition'));
        $this->assertStringNotContainsString("\n", (string) $export->headers->get('Content-Disposition'));
    }

    public function test_customer_create_route_and_resource_routes_work_without_500(): void
    {
        $this->actingAs($this->owner)->get('/customers/create')->assertRedirect();
        $this->actingAs($this->owner)->get('/categories/1')->assertStatus(405);
    }
}
