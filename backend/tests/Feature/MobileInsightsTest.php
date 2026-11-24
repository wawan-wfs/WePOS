<?php

namespace Tests\Feature;

use App\Models\Discount;
use App\Models\Modifier;
use App\Models\ModifierOption;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Services\MobileTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class MobileInsightsTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    private function api(User $user, string $path)
    {
        $token = app(MobileTokens::class)->issue($user);
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        return $this->getJson('/api/v1'.$path, ['Authorization' => 'Bearer '.$token]);
    }

    private function item(Store $store, string $name, int $stock): Product
    {
        return Product::create([
            'store_id' => $store->id, 'name' => $name, 'price' => 10000,
            'track_stock' => true, 'stock_quantity' => $stock,
            'low_stock_threshold' => 3, 'is_active' => true,
        ]);
    }

    private function otherStore(): Store
    {
        return Store::create(['name' => 'Other Phase 4 store', 'slug' => 'other-phase4', 'currency' => 'IDR']);
    }

    public function test_report_and_inventory_permissions_are_independent(): void
    {
        $this->api($this->cashier, '/insights/dashboard')->assertForbidden();
        $this->api($this->cashier, '/insights/inventory')->assertForbidden();
        $finance = User::factory()->create(['store_id' => $this->store->id]);
        $finance->givePermissionTo('view_reports');
        $this->api($finance, '/insights/dashboard')->assertOk()->assertJsonPath('transactions', 0);
        $this->api($finance, '/insights/inventory')->assertForbidden();
        $this->api($this->owner, '/insights/dashboard?period=invalid')->assertUnprocessable();
        $this->api($this->owner, '/insights/dashboard?from=2000-01-01')->assertUnprocessable();
    }

    public function test_dashboard_excludes_unpaid_refunded_deleted_and_foreign_orders(): void
    {
        $foreign = $this->otherStore();
        $foreignUser = User::factory()->create(['store_id' => $foreign->id]);
        $make = function (User $user, string $payment, string $status, int $total): Order {
            $order = Order::create([
                'store_id' => $user->store_id, 'user_id' => $user->id,
                'order_number' => 'TEST-'.Str::uuid(), 'order_type' => 'takeaway',
                'status' => $status, 'payment_status' => $payment,
                'subtotal' => $total, 'total' => $total,
            ]);
            if ($payment === 'paid') {
                Payment::create(['order_id' => $order->id, 'user_id' => $user->id,
                    'payment_method' => 'cash', 'amount' => $total, 'tendered_amount' => $total]);
            }
            return $order;
        };
        $make($this->cashier, 'paid', 'completed', 10000);
        $make($this->cashier, 'paid', 'processing', 20000);
        $make($this->cashier, 'unpaid', 'pending', 99999);
        $make($this->cashier, 'refunded', 'cancelled', 99999);
        $make($this->cashier, 'paid', 'completed', 99999)->delete();
        $make($foreignUser, 'paid', 'completed', 99999);

        $response = $this->api($this->owner, '/insights/dashboard?period=today&store_id='.$foreign->id)->assertOk();
        $this->assertEquals(30000, $response->json('revenue'));
        $this->assertEquals(15000, $response->json('average_order'));
        $response->assertJsonPath('transactions', 2)->assertJsonCount(1, 'payments');
        $this->assertEquals(30000, $response->json('payments.0.total'));
    }

    public function test_inventory_filters_scope_and_does_not_expose_cost(): void
    {
        $mine = $this->item($this->store, 'Phase4 low fixture', 2);
        $this->item($this->store, 'Phase4 out fixture', 0);
        $this->item($this->otherStore(), 'Phase4 foreign fixture', 1);
        $this->api($this->owner, '/insights/inventory?status=low&q=Phase4')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id)
            ->assertJsonMissingPath('data.0.cost_price');
        $this->api($this->owner, '/insights/inventory?status=out&q=Phase4')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Phase4 out fixture');
    }

    public function test_product_options_are_active_and_store_scoped(): void
    {
        $p = $this->item($this->store, 'Phase4 detail fixture', 5);
        $other = $this->otherStore();
        $foreign = $this->item($other, 'Phase4 foreign detail', 5);
        ProductVariant::create(['product_id' => $p->id, 'name' => 'Large', 'price' => 15000, 'sku' => 'P4-L', 'is_active' => true]);
        ProductVariant::create(['product_id' => $p->id, 'name' => 'Disabled', 'price' => 15000, 'sku' => 'P4-D', 'is_active' => false]);
        $modifier = Modifier::create(['store_id' => $this->store->id, 'name' => 'Topping', 'is_active' => true]);
        $option = ModifierOption::create(['modifier_id' => $modifier->id, 'name' => 'Cheese', 'price' => 1000, 'is_active' => true]);
        $foreignModifier = Modifier::create(['store_id' => $other->id, 'name' => 'Foreign modifier', 'is_active' => true]);
        $p->modifiers()->attach([$modifier->id, $foreignModifier->id]);
        $this->api($this->cashier, '/products/'.$p->id)->assertOk()
            ->assertJsonCount(1, 'variants')->assertJsonPath('variants.0.name', 'Large')
            ->assertJsonCount(1, 'modifiers')->assertJsonPath('modifiers.0.options.0.id', $option->id)
            ->assertJsonMissingPath('variants.0.cost_price');
        $this->api($this->cashier, '/products/'.$foreign->id)->assertNotFound();
        $this->api($this->cashier, '/products?q=Phase4%20detail')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_vouchers_preview_excludes_foreign_and_exhausted(): void
    {
        $valid = $this->voucher(['code' => 'P4-VALID']);
        $this->voucher(['code' => 'P4-USED', 'usage_count' => 1, 'usage_limit' => 1]);
        Discount::create([
            'store_id' => $this->otherStore()->id, 'name' => 'Foreign voucher', 'code' => 'P4-FOREIGN',
            'type' => 'fixed', 'value' => 1000, 'is_active' => true,
        ]);
        $this->api($this->cashier, '/vouchers')->assertOk()
            ->assertJsonPath('preview_only', true)->assertJsonFragment(['id' => $valid->id])
            ->assertJsonMissing(['code' => 'P4-USED'])->assertJsonMissing(['code' => 'P4-FOREIGN']);
    }
}
