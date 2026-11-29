<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\Table;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class SelfOrderTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    protected Table $table;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootPos();
        $this->table = Table::create([
            'store_id' => $this->store->id,
            'name' => 'Meja 9',
            'capacity' => 4,
            'zone' => 'Outdoor',
            'status' => 'available',
        ]);
    }

    public function test_every_table_gets_its_own_link(): void
    {
        $this->assertNotEmpty($this->table->order_token);
        $this->assertSame(40, strlen($this->table->order_token));

        $second = Table::create(['store_id' => $this->store->id, 'name' => 'Meja 10', 'capacity' => 2, 'status' => 'available']);

        $this->assertNotSame($this->table->order_token, $second->order_token);
    }

    public function test_guests_can_open_the_menu_from_a_table_qr(): void
    {
        $this->get("/self-order/{$this->table->order_token}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('SelfOrder/Index')
                ->where('table.name', 'Meja 9')
                ->has('products', Product::where('store_id', $this->store->id)->where('is_active', true)->count()));
    }

    public function test_a_guest_order_lands_unpaid_on_the_kasir_screen(): void
    {
        $this->openShift($this->cashier);
        $product = $this->product('Nasi Goreng Special');

        $this->post("/self-order/{$this->table->order_token}", [
            'customer_name' => 'Budi',
            'idempotency_key' => 'self-meja9-1',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertRedirect()->assertSessionHas('self_order');

        $order = Order::withoutGlobalScope('store')->where('store_id', $this->store->id)->latest('id')->firstOrFail();

        $this->assertSame('dine_in', $order->order_type);
        $this->assertSame('Meja 9', $order->table_number);
        $this->assertSame('pending', $order->status);
        $this->assertSame('unpaid', $order->payment_status);
        $this->assertSame($this->cashier->id, $order->user_id);
        $this->assertEquals(25000, $order->total); // price comes from the database, not the QR page
        $this->assertStringContainsString('Budi', (string) $order->notes);
    }

    public function test_the_same_scan_cannot_create_two_orders(): void
    {
        $this->openShift($this->cashier);
        $product = $this->product('Nasi Goreng Special');
        $payload = [
            'idempotency_key' => 'self-meja9-double',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ];

        $this->post("/self-order/{$this->table->order_token}", $payload)->assertRedirect();
        $this->post("/self-order/{$this->table->order_token}", $payload)->assertRedirect();

        $this->assertSame(1, Order::withoutGlobalScope('store')->where('store_id', $this->store->id)->count());
    }

    public function test_a_product_from_another_store_cannot_be_ordered(): void
    {
        $this->openShift($this->cashier);

        $other = $this->store->replicate();
        $other->name = 'Toko Lain';
        $other->slug = 'toko-lain';
        $other->save();

        $foreign = Product::withoutGlobalScopes()->where('store_id', $this->store->id)->firstOrFail()->replicate();
        $foreign->store_id = $other->id;
        $foreign->sku = 'FOREIGN-1';
        $foreign->save();

        $this->post("/self-order/{$this->table->order_token}", [
            'items' => [['product_id' => $foreign->id, 'quantity' => 1]],
        ])->assertStatus(422);

        $this->assertSame(0, Order::withoutGlobalScope('store')->count());
    }

    public function test_an_unknown_or_closed_table_is_not_found(): void
    {
        $this->get('/self-order/'.str_repeat('x', 40))->assertNotFound();

        $this->table->update(['is_active' => false]);
        $this->get("/self-order/{$this->table->order_token}")->assertNotFound();
    }

    public function test_no_shift_open_means_no_self_order(): void
    {
        $product = $this->product('Nasi Goreng Special');

        $this->post("/self-order/{$this->table->order_token}", [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertStatus(422)->assertJson(['success' => false]);
    }

    public function test_self_order_is_rate_limited(): void
    {
        $this->openShift($this->cashier);
        $product = $this->product('Nasi Goreng Special');

        for ($i = 0; $i < 10; $i++) {
            $this->post("/self-order/{$this->table->order_token}", [
                'idempotency_key' => "self-rl-{$i}",
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
            ])->assertRedirect();
        }

        $this->post("/self-order/{$this->table->order_token}", [
            'idempotency_key' => 'self-rl-11',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertStatus(429);
    }
}
