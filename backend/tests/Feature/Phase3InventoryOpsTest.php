<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\Modifier;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Table;
use App\Services\OrderException;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class Phase3InventoryOpsTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    public function test_variant_stock_is_checked_deducted_on_pay_and_restored_on_refund(): void
    {
        $shift = $this->openShift($this->cashier);
        $product = $this->product('Nasi Goreng Special');
        $product->update(['track_stock' => true, 'stock_quantity' => 50, 'has_variants' => true]);

        $variant = $product->variants()->create([
            'name' => 'Jumbo',
            'price' => 32000,
            'cost_price' => 14000,
            'stock_quantity' => 3,
            'is_active' => true,
        ]);

        $service = app(OrderService::class);

        // Requesting 4 when variant only has 3 must fail
        try {
            $service->price($this->store, [
                ['product_id' => $product->id, 'variant_id' => $variant->id, 'quantity' => 4],
            ]);
            $service->create($this->cashier, $shift, [
                'order_type' => 'takeaway',
                'items' => [['product_id' => $product->id, 'variant_id' => $variant->id, 'quantity' => 4]],
            ]);
            $this->fail('Expected OrderException for insufficient variant stock.');
        } catch (OrderException $e) {
            $this->assertStringContainsString('Jumbo', $e->getMessage());
        }

        // Order 2 -> pay -> variant stock becomes 1
        $order = $service->create($this->cashier, $shift, [
            'order_type' => 'takeaway',
            'items' => [['product_id' => $product->id, 'variant_id' => $variant->id, 'quantity' => 2]],
        ]);
        $order = $service->pay($order, $this->cashier, [
            ['payment_method' => 'cash', 'amount' => 64000],
        ]);
        $this->assertSame(1, $variant->fresh()->stock_quantity);
        $this->assertSame('Nasi Goreng Special (Jumbo)', $order->items->first()->name);

        // Refund restores variant stock back to 3
        $service->refund($order, $this->owner, 'Salah input');
        $this->assertSame(3, $variant->fresh()->stock_quantity);
    }

    public function test_bom_recipe_deducts_ingredients_snapshots_hpp_and_restores_on_refund(): void
    {
        $shift = $this->openShift($this->cashier);
        $beans = Ingredient::create([
            'store_id' => $this->store->id,
            'name' => 'Biji Kopi',
            'unit' => 'gr',
            'stock_quantity' => 100,
            'low_stock_threshold' => 25,
            'cost_per_unit' => 300, // 20gr = 6,000
            'is_active' => true,
        ]);
        $milk = Ingredient::create([
            'store_id' => $this->store->id,
            'name' => 'Susu Segar',
            'unit' => 'ml',
            'stock_quantity' => 500,
            'low_stock_threshold' => 100,
            'cost_per_unit' => 20, // 150ml = 3,000
            'is_active' => true,
        ]);

        $coffee = Product::create([
            'store_id' => $this->store->id,
            'name' => 'Latte',
            'price' => 25000,
            'cost_price' => 1000,
            'unit' => 'cup',
            'track_stock' => false,
            'is_active' => true,
        ]);

        $this->actingAs($this->owner)
            ->put("/products/{$coffee->id}/recipes", [
                'recipes' => [
                    ['ingredient_id' => $beans->id, 'quantity' => 20],
                    ['ingredient_id' => $milk->id, 'quantity' => 150],
                ],
                'apply_bom_cost' => true,
            ])
            ->assertRedirect();

        // 20*300 + 150*20 = 9,000 HPP
        $this->assertEquals(9000.0, (float) $coffee->fresh()->cost_price);

        $service = app(OrderService::class);
        try {
            $service->create($this->cashier, $shift, [
                'order_type' => 'takeaway',
                'items' => [['product_id' => $coffee->id, 'quantity' => 4]], // uses 80gr beans, 600ml -> 600ml > 500ml!
            ]);
            $this->fail('Expected insufficient ingredient stock exception.');
        } catch (OrderException $e) {
            $this->assertStringContainsString('Susu Segar', $e->getMessage());
        }
    }

    public function test_bom_deduction_hpp_snapshot_and_pnl_reporting(): void
    {
        $shift = $this->openShift($this->cashier);
        $beans = Ingredient::create([
            'store_id' => $this->store->id,
            'name' => 'Biji Kopi',
            'unit' => 'gr',
            'stock_quantity' => 100,
            'low_stock_threshold' => 25,
            'cost_per_unit' => 300,
            'is_active' => true,
        ]);

        $coffee = Product::create([
            'store_id' => $this->store->id,
            'name' => 'Espresso',
            'price' => 20000,
            'cost_price' => 0,
            'unit' => 'cup',
            'track_stock' => false,
            'is_active' => true,
        ]);

        ProductRecipe::create([
            'store_id' => $this->store->id,
            'product_id' => $coffee->id,
            'ingredient_id' => $beans->id,
            'quantity' => 18, // HPP = 5,400
        ]);

        $service = app(OrderService::class);
        $order = $service->create($this->cashier, $shift, [
            'order_type' => 'takeaway',
            'items' => [['product_id' => $coffee->id, 'quantity' => 2]],
        ]);
        $order = $service->pay($order, $this->cashier, [
            ['payment_method' => 'cash', 'amount' => 40000],
        ]);

        $this->assertEquals(64.0, (float) $beans->fresh()->stock_quantity);
        $this->assertEquals(5400.0, (float) $order->items->first()->cost_price);

        // Changing ingredient price later must NOT rewrite historical OrderItem.cost_price
        $beans->update(['cost_per_unit' => 500]);
        $this->assertEquals(5400.0, (float) $order->items->first()->fresh()->cost_price);

        // Reports page shows P&L with COGS = 2 * 5,400 = 10,800, Gross Profit = 29,200
        $this->actingAs($this->owner)
            ->get('/reports?period=today')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('pnl.net_sales', fn ($v) => (float) $v === 40000.0)
                ->where('pnl.cogs', fn ($v) => (float) $v === 10800.0)
                ->where('pnl.gross_profit', fn ($v) => (float) $v === 29200.0)
            );

        // P&L CSV export works
        $this->actingAs($this->owner)
            ->get('/export/pnl?period=today')
            ->assertOk();

        // Refund restores beans back to 100gr
        $service->refund($order, $this->owner, 'Batal');
        $this->assertEquals(100.0, (float) $beans->fresh()->stock_quantity);
    }

    public function test_pb1_tax_on_service_charge_and_cash_rounding_in_order_service(): void
    {
        $this->store->update([
            'tax_rate' => 10,
            'service_charge' => 10,
            'settings' => array_merge($this->store->settings, [
                'tax_enabled' => true,
                'tax_inclusive' => false,
                'tax_on_service_charge' => true,
                'service_charge_enabled' => true,
                'service_charge_percentage' => 10,
                'cash_rounding' => 500,
            ]),
        ]);

        $product = Product::create([
            'store_id' => $this->store->id,
            'name' => 'Menu PB1',
            'price' => 10100,
            'unit' => 'porsi',
            'track_stock' => false,
            'is_active' => true,
        ]);

        $priced = app(OrderService::class)->price($this->store, [
            ['product_id' => $product->id, 'quantity' => 1],
        ]);

        // 10,100 + 10% service (1,010) = 11,110 -> 10% PB1 = 1,111 -> raw 12,221 -> rounded 500 = 12,000
        $this->assertEquals(1010.0, $priced['service_charge']);
        $this->assertEquals(1111.0, $priced['tax_amount']);
        $this->assertEquals(12000.0, $priced['total']);
    }

    public function test_partial_po_receive_updates_weighted_average_cost_and_status(): void
    {
        $supplier = Supplier::create(['store_id' => $this->store->id, 'name' => 'PT Bahan Jaya', 'is_active' => true]);
        $product = Product::create([
            'store_id' => $this->store->id,
            'name' => 'Gula Aren',
            'price' => 30000,
            'cost_price' => 10000,
            'stock_quantity' => 10,
            'track_stock' => true,
            'unit' => 'kg',
            'is_active' => true,
        ]);

        $po = PurchaseOrder::create([
            'store_id' => $this->store->id,
            'supplier_id' => $supplier->id,
            'user_id' => $this->owner->id,
            'po_number' => 'PO-TEST-001',
            'status' => 'ordered',
            'order_date' => now(),
            'expected_date' => now()->addDay(),
        ]);

        $poItem = $po->items()->create([
            'product_id' => $product->id,
            'quantity' => 20,
            'unit_price' => 16000,
        ]);
        $po->calculateTotal();

        // Receive 10 first -> partial, weighted avg cost = (10*10000 + 10*16000) / 20 = 13,000
        $this->actingAs($this->owner)
            ->post("/purchase-orders/{$po->id}/receive", [
                'items' => [['id' => $poItem->id, 'quantity' => 10]],
            ])
            ->assertRedirect();

        $this->assertSame('partial', $po->fresh()->status);
        $this->assertSame(10, $poItem->fresh()->received_quantity);
        $this->assertSame(20, $product->fresh()->stock_quantity);
        $this->assertEquals(13000.0, (float) $product->fresh()->cost_price);

        // Receive remaining 10 -> received, weighted avg cost = (20*13000 + 10*16000) / 30 = 14,000
        $this->actingAs($this->owner)
            ->post("/purchase-orders/{$po->id}/receive", [
                'items' => [['id' => $poItem->id, 'quantity' => 10]],
            ])
            ->assertRedirect();

        $this->assertSame('received', $po->fresh()->status);
        $this->assertSame(20, $poItem->fresh()->received_quantity);
        $this->assertSame(30, $product->fresh()->stock_quantity);
        $this->assertEquals(14000.0, (float) $product->fresh()->cost_price);
    }

    public function test_ingredients_page_and_waste_ledger_and_self_order_with_variant_and_modifier(): void
    {
        $ingredient = Ingredient::create([
            'store_id' => $this->store->id,
            'name' => 'Keju Cheddar',
            'unit' => 'gr',
            'stock_quantity' => 1000,
            'cost_per_unit' => 120,
            'is_active' => true,
        ]);

        $this->actingAs($this->owner)->get('/ingredients')->assertOk();

        $this->actingAs($this->owner)
            ->post("/ingredients/{$ingredient->id}/adjust", [
                'type' => 'waste',
                'quantity' => 50,
                'notes' => 'Basi',
            ])
            ->assertRedirect();

        $this->assertEquals(950.0, (float) $ingredient->fresh()->stock_quantity);

        // Self-order with variant & modifier
        $this->openShift($this->cashier);
        $table = Table::create(['store_id' => $this->store->id, 'name' => 'Meja 9', 'capacity' => 4, 'is_active' => true]);
        $product = $this->product('Nasi Goreng Special');
        $variant = $product->variants()->create(['name' => 'Spesial', 'price' => 30000, 'stock_quantity' => 10, 'is_active' => true]);
        $modifier = Modifier::create(['store_id' => $this->store->id, 'name' => 'Level', 'is_required' => true, 'min_selections' => 1, 'max_selections' => 1, 'is_active' => true]);
        $option = $modifier->options()->create(['name' => 'Pedas', 'price' => 2000, 'is_active' => true]);
        $product->modifiers()->attach($modifier->id);

        $this->get("/self-order/{$table->order_token}")->assertOk();

        $this->post("/self-order/{$table->order_token}", [
            'customer_name' => 'Andi',
            'items' => [[
                'product_id' => $product->id,
                'variant_id' => $variant->id,
                'quantity' => 1,
                'modifiers' => [['modifier_option_id' => $option->id]],
            ]],
        ])->assertRedirect();

        $order = Order::where('store_id', $this->store->id)->where('table_number', 'Meja 9')->latest('id')->first();
        $this->assertNotNull($order);
        $this->assertEquals(32000.0, (float) $order->total);
        $this->assertSame('Nasi Goreng Special (Spesial)', $order->items->first()->name);
    }
}
