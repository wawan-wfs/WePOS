<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\PurchaseOrder;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class Phase4SecurityPerformanceTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    public function test_health_route_and_security_headers_are_present_on_web_and_api(): void
    {
        $this->get('/up')->assertOk();

        $web = $this->get('/login')->assertOk();
        $web->assertHeader('X-Content-Type-Options', 'nosniff');
        $web->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $web->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $web->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()');

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $this->cashier->email,
            'password' => 'password',
        ])->assertOk()->json('token');

        $api = $this->getJson('/api/v1/auth/user', [
            'Authorization' => 'Bearer '.$token,
        ])->assertOk();
        $api->assertHeader('X-Content-Type-Options', 'nosniff');
        $api->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $api->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_backup_routes_require_owner_role_even_with_manage_settings_permission(): void
    {
        // Grant manage_settings to manager to ensure role:owner still protects /backup
        $managerRole = Role::findByName('manager', 'web');
        $managerRole->givePermissionTo('manage_settings');

        $this->actingAs($this->owner)->get('/backup')->assertOk();
        $this->actingAs($this->manager)->get('/backup')->assertForbidden();
        $this->actingAs($this->cashier)->get('/backup')->assertForbidden();
    }

    public function test_cross_store_isolation_for_ingredients_recipes_and_purchase_orders(): void
    {
        $otherStore = Store::create([
            'name' => 'Toko Tetangga',
            'slug' => 'toko-tetangga',
            'settings' => Store::defaultSettings(),
        ]);
        $otherOwner = User::factory()->create(['store_id' => $otherStore->id]);
        $otherOwner->assignRole(Role::findByName('owner', 'web'));

        $ingredient = Ingredient::create([
            'store_id' => $otherStore->id,
            'name' => 'Bahan Rahasia',
            'unit' => 'gr',
            'stock_quantity' => 500,
            'cost_per_unit' => 100,
            'is_active' => true,
        ]);

        $supplier = Supplier::create(['store_id' => $otherStore->id, 'name' => 'Supplier Lain', 'is_active' => true]);
        $po = PurchaseOrder::create([
            'store_id' => $otherStore->id,
            'supplier_id' => $supplier->id,
            'user_id' => $otherOwner->id,
            'po_number' => 'PO-OTHER-01',
            'status' => 'ordered',
            'order_date' => now(),
            'expected_date' => now()->addDay(),
        ]);

        // Owner of store A cannot touch store B's ingredient, recipe, or PO (BelongsToStore hides cross-store rows as 404)
        $this->actingAs($this->owner)->put("/ingredients/{$ingredient->id}", [
            'name' => 'Dibajak',
            'unit' => 'gr',
        ])->assertNotFound();

        $this->actingAs($this->owner)->post("/ingredients/{$ingredient->id}/adjust", [
            'type' => 'waste',
            'quantity' => 10,
        ])->assertNotFound();

        $this->actingAs($this->owner)->delete("/ingredients/{$ingredient->id}")->assertNotFound();

        $product = $this->product('Nasi Goreng Special');
        $this->actingAs($this->owner)
            ->put("/products/{$product->id}/recipes", [
                'recipes' => [['ingredient_id' => $ingredient->id, 'quantity' => 10]],
            ])
            ->assertSessionHasErrors('recipes.0.ingredient_id');

        $this->actingAs($this->owner)->post("/purchase-orders/{$po->id}/receive")->assertNotFound();
    }

    public function test_phase4_performance_indexes_exist(): void
    {
        $this->assertTrue(Schema::hasIndex('orders', 'orders_store_rev_created_idx'));
        $this->assertTrue(Schema::hasIndex('orders', 'orders_store_shift_idx'));
        $this->assertTrue(Schema::hasIndex('order_items', 'order_items_order_product_idx'));
        $this->assertTrue(Schema::hasIndex('stock_ledgers', 'stock_ledgers_store_created_idx'));
        $this->assertTrue(Schema::hasIndex('shifts', 'shifts_store_user_status_idx'));
        $this->assertTrue(Schema::hasIndex('payments', 'payments_order_method_idx'));
    }
}
