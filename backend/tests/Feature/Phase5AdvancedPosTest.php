<?php

namespace Tests\Feature;

use App\Models\CashDrawerLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Refund;
use App\Models\Table;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class Phase5AdvancedPosTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    public function test_product_variants_crud_and_pos_variant_checkout_syncs_stock(): void
    {
        $this->openShift($this->owner);

        $response = $this->actingAs($this->owner)->post('/products', [
            'name' => 'Kopi Signature',
            'price' => 25000,
            'cost_price' => 10000,
            'unit' => 'gelas',
            'track_stock' => true,
            'is_active' => true,
            'variants_submitted' => true,
            'variants' => [
                [
                    'name' => 'Regular',
                    'price' => 25000,
                    'cost_price' => 9000,
                    'stock_quantity' => 8,
                    'sku' => 'KS-REG',
                    'barcode' => '8991001001',
                    'is_active' => true,
                ],
                [
                    'name' => 'Large',
                    'price' => 32000,
                    'cost_price' => 12000,
                    'stock_quantity' => 5,
                    'sku' => 'KS-LRG',
                    'barcode' => '8991001002',
                    'is_active' => true,
                ],
            ],
        ]);
        $response->assertRedirect(route('products.index'));

        $product = Product::where('store_id', $this->store->id)->where('name', 'Kopi Signature')->firstOrFail();
        $this->assertTrue($product->has_variants);
        $this->assertSame(13, (int) $product->stock_quantity);
        $this->assertCount(2, $product->variants);

        $large = $product->variants()->where('name', 'Large')->firstOrFail();

        // Update variants: update Large, remove Regular, add Jumbo
        $this->actingAs($this->owner)->put("/products/{$product->id}", [
            'name' => 'Kopi Signature',
            'price' => 25000,
            'unit' => 'gelas',
            'track_stock' => true,
            'is_active' => true,
            'variants_submitted' => true,
            'variants' => [
                [
                    'id' => $large->id,
                    'name' => 'Large',
                    'price' => 33000,
                    'stock_quantity' => 6,
                    'barcode' => '8991001002',
                    'is_active' => true,
                ],
                [
                    'name' => 'Jumbo',
                    'price' => 40000,
                    'stock_quantity' => 4,
                    'barcode' => '8991001003',
                    'is_active' => true,
                ],
            ],
        ])->assertRedirect(route('products.index'));

        $product->refresh();
        $large->refresh();
        $this->assertCount(2, $product->variants);
        $this->assertSame(10, (int) $product->stock_quantity);
        $this->assertSame(33000.0, (float) $large->price);

        // POS index exposes variants and checkout deducts variant + product stock
        $posRes = $this->actingAs($this->owner)->get('/pos');
        $posRes->assertOk();

        $orderId = $this->sale($this->owner, [
            $this->line($product, 2, ['variant_id' => $large->id]),
        ]);

        $order = Order::with('items')->findOrFail($orderId);
        $this->assertSame(66000.0, (float) $order->total);
        $this->assertSame($large->id, $order->items->first()->variant_id);

        $product->refresh();
        $large->refresh();
        $this->assertSame(8, (int) $product->stock_quantity);
        $this->assertSame(4, (int) $large->stock_quantity);
    }

    public function test_open_bill_append_move_table_and_split_bill_by_items(): void
    {
        $this->openShift($this->cashier);
        $this->configureStore([
            'tax_enabled' => true,
            'tax_inclusive' => false,
            'service_charge_enabled' => true,
            'service_charge_percentage' => 10,
        ], ['tax_rate' => 10, 'service_charge' => 10]);

        $tableA = Table::create([
            'store_id' => $this->store->id,
            'name' => 'Meja Uji A',
            'capacity' => 4,
            'zone' => 'Indoor',
            'status' => 'available',
        ]);
        $tableB = Table::create([
            'store_id' => $this->store->id,
            'name' => 'Meja Uji B',
            'capacity' => 4,
            'zone' => 'Indoor',
            'status' => 'available',
        ]);

        $espresso = $this->product('Kopi Susu');
        $latte = $this->product('Es Teh Manis');
        $startStockEspresso = (int) $espresso->stock_quantity;
        $startStockLatte = (int) $latte->stock_quantity;

        // 1. Create open bill on Meja Uji A (1x Espresso)
        $created = $this->createOrder($this->cashier, [
            $this->line($espresso, 1),
        ], [
            'order_type' => 'dine_in',
            'table_number' => $tableA->name,
        ])->assertOk();

        $orderId = $created->json('order.id');
        $order = Order::findOrFail($orderId);
        $this->assertSame($tableA->id, $order->table_id);

        // 2. Append 2x Caffe Latte to existing open bill
        $this->actingAs($this->cashier)->patchJson("/pos/orders/{$orderId}", [
            'items' => [$this->line($latte, 2)],
        ])->assertOk();

        $order->refresh()->load('items');
        $this->assertCount(2, $order->items);
        $expectedSubtotal = (float) $espresso->price + ((float) $latte->price * 2);
        $this->assertSame(round($expectedSubtotal), (float) $order->subtotal);

        // 3. Move table from Meja Uji A -> Meja Uji B
        $this->actingAs($this->cashier)->postJson("/pos/orders/{$orderId}/move-table", [
            'table_number' => $tableB->name,
        ])->assertOk();

        $order->refresh();
        $tableA->refresh();
        $tableB->refresh();
        $this->assertSame($tableB->name, $order->table_number);
        $this->assertSame($tableB->id, $order->table_id);
        $this->assertSame('available', $tableA->status);
        $this->assertSame('occupied', $tableB->status);

        // 4. Split 1x Caffe Latte onto a new child order
        $latteItem = $order->items()->where('product_id', $latte->id)->firstOrFail();
        $splitRes = $this->actingAs($this->cashier)->postJson("/pos/orders/{$orderId}/split", [
            'items' => [
                ['order_item_id' => $latteItem->id, 'quantity' => 1],
            ],
        ])->assertOk();

        $childId = $splitRes->json('split_order.id');
        $child = Order::with('items')->findOrFail($childId);
        $order->refresh()->load('items');

        $this->assertSame($order->id, $child->parent_order_id);
        $this->assertSame(1, (int) $child->items->firstWhere('product_id', $latte->id)->quantity);
        $this->assertSame(1, (int) $order->items->firstWhere('product_id', $latte->id)->quantity);

        // Paying both deducts stock cleanly once per quantity without double-deduction
        $this->payOrder($this->cashier, $order->id, [['payment_method' => 'cash', 'amount' => (float) $order->total]])->assertOk();
        $this->payOrder($this->cashier, $child->id, [['payment_method' => 'cash', 'amount' => (float) $child->total]])->assertOk();

        $espresso->refresh();
        $latte->refresh();
        $this->assertSame($startStockEspresso - 1, (int) $espresso->stock_quantity);
        $this->assertSame($startStockLatte - 2, (int) $latte->stock_quantity);
    }

    public function test_blind_shift_close_masks_expected_cash_and_z_report_loads(): void
    {
        $this->configureStore(['blind_shift_close' => true]);
        $shift = $this->openShift($this->cashier, 200000);
        $espresso = $this->product('Nasi Goreng Special');
        $this->sale($this->cashier, [$this->line($espresso, 2)], [], 'cash', 100000);

        // Web current shift masks expected_cash & cash_sales
        $this->actingAs($this->cashier)
            ->getJson('/shifts/current')
            ->assertOk()
            ->assertJsonPath('blind_close', true)
            ->assertJsonPath('stats.expected_cash', null)
            ->assertJsonPath('stats.cash_sales', null);

        // Mobile summary masks expected_cash & cash_sales too
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $this->cashier->email,
            'password' => 'password',
        ])->assertOk()->json('token');

        $this->getJson('/api/v1/shift/summary', [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.blind_close', true)
            ->assertJsonPath('data.expected_cash', null)
            ->assertJsonPath('data.cash_sales', null);

        // Mobile cash-log creates a cash_in entry on open shift
        $this->postJson('/api/v1/shift/cash-log', [
            'type' => 'cash_in',
            'amount' => 50000,
            'reason' => 'Tambah kembalian',
        ], [
            'Authorization' => 'Bearer '.$token,
        ])->assertCreated()->assertJsonPath('data.type', 'cash_in');

        $this->assertDatabaseHas('cash_drawer_logs', [
            'shift_id' => $shift->id,
            'type' => 'cash_in',
            'amount' => 50000,
        ]);

        // Z-Report route renders cleanly for the cashier/manager
        $this->actingAs($this->cashier)
            ->get("/shifts/{$shift->id}/report")
            ->assertOk();
    }

    public function test_supervisor_pin_override_and_cross_shift_cash_refund_drawer_log(): void
    {
        // Configure 6-digit PIN on manager
        $this->actingAs($this->owner)
            ->post("/employees/{$this->manager->id}/pin", ['pin' => '135790'])
            ->assertRedirect();

        $this->manager->refresh();
        $this->assertTrue(Hash::check('135790', $this->manager->pin_hash));

        // Cashier can verify supervisor PIN
        $this->actingAs($this->cashier)->postJson('/pos/verify-pin', [
            'pin' => '999999',
            'permission' => 'refund_orders',
        ])->assertStatus(422);

        $this->actingAs($this->cashier)->postJson('/pos/verify-pin', [
            'pin' => '135790',
            'permission' => 'refund_orders',
        ])->assertOk()->assertJsonPath('supervisor.id', $this->manager->id);

        // Shift 1: sale in cash then close shift
        $shift1 = $this->openShift($this->owner, 100000);
        $latte = $this->product('Kopi Susu');
        $orderId = $this->sale($this->owner, [$this->line($latte, 1)]);
        $shift1->close(100000 + (float) $latte->price);

        // Shift 2: cashier opens new shift and refunds shift 1 cash order using manager PIN
        $shift2 = $this->openShift($this->cashier, 300000);

        // Without PIN, cashier (no refund_orders permission) is rejected
        $this->actingAs($this->cashier)->postJson("/pos/orders/{$orderId}/refund", [
            'reason' => 'Pelanggan komplain',
        ])->assertForbidden();

        // With manager's supervisor PIN, refund succeeds and logs approved_by + cash_out on shift 2
        $this->actingAs($this->cashier)->postJson("/pos/orders/{$orderId}/refund", [
            'reason' => 'Pelanggan komplain',
            'supervisor_pin' => '135790',
        ])->assertOk();

        $refund = Refund::where('order_id', $orderId)->firstOrFail();
        $this->assertSame($this->manager->id, $refund->approved_by);

        $cashLog = CashDrawerLog::where('shift_id', $shift2->id)->where('type', 'cash_out')->first();
        $this->assertNotNull($cashLog);
        $this->assertSame((float) $latte->price, (float) $cashLog->amount);
    }

    public function test_table_positions_endpoint_persists_layout_coordinates(): void
    {
        $t1 = Table::create(['store_id' => $this->store->id, 'name' => 'Layout 1', 'capacity' => 2]);
        $t2 = Table::create(['store_id' => $this->store->id, 'name' => 'Layout 2', 'capacity' => 4]);

        $this->actingAs($this->owner)->postJson('/tables/positions', [
            'tables' => [
                ['id' => $t1->id, 'position_x' => 180, 'position_y' => 0],
                ['id' => $t2->id, 'position_x' => 0, 'position_y' => 180],
            ],
        ])->assertOk();

        $this->assertSame(180, $t1->fresh()->position_x);
        $this->assertSame(180, $t2->fresh()->position_y);
    }
}
