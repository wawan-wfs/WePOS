<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\Supplier;
use App\Models\Table;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

/**
 * Every Inertia page must render for the owner with realistic data (guards against
 * schema drift: wrong column names, MySQL-only SQL on SQLite, missing props, …).
 */
class PagesSmokeTest extends TestCase
{
    use PosFixtures;
    use RefreshDatabase;

    private int $orderId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos(['kitchen_display_enabled' => true]);

        $shift = $this->openShift($this->owner);
        $customer = Customer::first();

        $this->orderId = $this->sale($this->owner, [
            $this->line($this->product('Nasi Goreng Special'), 2),
            $this->line($this->product('Es Teh Manis'), 2),
        ], ['order_type' => 'dine_in', 'table_number' => 'Meja 1', 'customer_id' => $customer->id]);

        // a few historic, completed orders so charts have data
        foreach ([1, 2, 3] as $daysAgo) {
            $id = $this->sale($this->owner, [$this->line($this->product('Kopi Susu'), $daysAgo)], ['order_type' => 'delivery']);
            Order::whereKey($id)->update(['created_at' => now()->subDays($daysAgo)]);
        }

        Table::create(['store_id' => $this->store->id, 'name' => 'Meja 1', 'capacity' => 4, 'zone' => 'Indoor']);
        Table::create(['store_id' => $this->store->id, 'name' => 'Meja 2', 'capacity' => 2, 'zone' => 'Outdoor']);
        Supplier::create(['store_id' => $this->store->id, 'name' => 'PT Sumber', 'contact_person' => 'Budi', 'phone' => '021']);
        Notification::create(['store_id' => $this->store->id, 'type' => 'order', 'title' => 'Tes', 'message' => 'Pesan tes']);
        $this->voucher();
        unset($shift);
    }

    public static function pages(): array
    {
        return array_map(fn ($url) => [$url], [
            '/dashboard', '/pos', '/orders', '/orders?status=active', '/orders?search=ORD&payment_status=paid',
            '/tables', '/reservations', '/kitchen',
            '/products', '/products/create', '/categories', '/modifiers', '/discounts',
            '/inventory', '/ingredients', '/stock-opname', '/suppliers', '/purchase-orders', '/stock-transfers',
            '/customers', '/customers?tier=bronze&sort=total_spent&dir=desc', '/shifts', '/expenses',
            '/reports', '/reports?period=month', '/reports?period=year', '/reports?from=2024-01-01&to=2024-02-01', '/reports/consolidated', '/analytics',
            '/attendance', '/attendance/kiosk', '/employees', '/roles',
            '/storesetting', '/settings/receipt', '/settings/tax', '/settings/notifications', '/settings/appearance',
            '/activity-log', '/backup', '/notifications',
        ]);
    }

    /** @dataProvider pages */
    #[\PHPUnit\Framework\Attributes\DataProvider('pages')]
    public function test_page_renders_for_owner(string $url): void
    {
        $this->actingAs($this->owner)->get($url)->assertOk();
    }

    public function test_detail_pages_render(): void
    {
        $customer = Customer::first();
        $product = $this->product('Nasi Goreng Special');
        $shift = $this->owner->shifts()->first();

        $this->actingAs($this->owner)->get("/orders/{$this->orderId}")->assertOk()
            ->assertInertia(fn ($p) => $p->component('Orders/Show')->where('can.refund', true));
        $this->actingAs($this->owner)->get("/receipt/{$this->orderId}")->assertOk();
        $this->actingAs($this->owner)->getJson("/receipt/{$this->orderId}/data")->assertOk()->assertJsonPath('success', true);
        $this->actingAs($this->owner)->get("/customers/{$customer->id}")->assertOk();
        $this->actingAs($this->owner)->get("/products/{$product->id}")->assertOk();
        $this->actingAs($this->owner)->get("/products/{$product->id}/edit")->assertOk();
        $this->actingAs($this->owner)->get("/shifts/{$shift->id}")->assertOk();
    }

    public function test_dashboard_numbers_match_the_sales(): void
    {
        $this->actingAs($this->owner)->get('/dashboard')
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                // today: 2×25.000 + 2×5.000 = 60.000 (historic orders are in the past)
                ->where('stats.revenue_today', 60000)
                ->where('stats.transactions_today', 1)
                ->has('weekly', 7)
                ->has('hourly')
                ->where('live.kitchen_queue', 1));
    }

    public function test_reports_exclude_refunded_orders(): void
    {
        $before = $this->actingAs($this->owner)->get('/reports?period=month')->viewData('page')['props']['stats']['revenue'];

        $this->actingAs($this->owner)->postJson("/pos/orders/{$this->orderId}/refund", ['reason' => 'tes'])->assertOk();

        $after = $this->actingAs($this->owner)->get('/reports?period=month')->viewData('page')['props']['stats']['revenue'];
        $this->assertEquals($before - 60000, $after);
    }

    public function test_analytics_and_reservations_work_with_data(): void
    {
        $table = Table::first();
        Reservation::create([
            'store_id' => $this->store->id, 'table_id' => $table->id, 'customer_name' => 'Ani', 'customer_phone' => '081',
            'date' => today(), 'time' => '19:00:00', 'duration' => 2, 'party_size' => 2, 'status' => 'confirmed',
        ]);

        $this->actingAs($this->owner)->get('/analytics')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Analytics/Index')->has('revenueTrend', 12)->has('salesByHour', 15));
        $this->actingAs($this->owner)->get('/reservations')->assertOk();
        $this->actingAs($this->owner)->get('/tables')->assertOk();
    }

    public function test_sales_export_is_a_csv_and_neutralises_formulas(): void
    {
        // Point at the customer actually attached to the order: `first()` has no defined
        // row order once the store scope adds a WHERE clause.
        $order = Order::findOrFail($this->orderId);
        Customer::findOrFail($order->customer_id)->update(['name' => '=HYPERLINK("http://evil")']);

        $res = $this->actingAs($this->owner)->get('/export/sales?period=month')->assertOk();
        $csv = $res->streamedContent();

        $this->assertStringContainsString('No. Order', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        auth()->logout(); // fixtures acted as a user while seeding sales
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/pos')->assertRedirect('/login');
    }

    public function test_login_page_and_landing_render_for_guests(): void
    {
        auth()->logout();
        $this->get('/')->assertOk();
        $this->get('/login')->assertOk();
    }
}
