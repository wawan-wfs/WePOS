<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockLedger;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class InventoryFlowTest extends TestCase
{
    use PosFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    private function supplier(array $attrs = []): Supplier
    {
        return Supplier::create(array_merge([
            'store_id' => $this->store->id,
            'name' => 'PT Sumber Jaya',
            'contact_person' => 'Budi',
            'phone' => '021-123',
        ], $attrs));
    }

    public function test_stock_opname_adjusts_stock_and_writes_ledger_entries(): void
    {
        $nasi = $this->product('Nasi Goreng Special');   // 100
        $teh = $this->product('Es Teh Manis');           // 200

        $this->actingAs($this->owner)->post('/stock-opname', [
            'items' => [
                ['product_id' => $nasi->id, 'actual_quantity' => 90],
                ['product_id' => $teh->id, 'actual_quantity' => 200], // unchanged
            ],
            'notes' => 'Opname akhir bulan',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(90, $nasi->fresh()->stock_quantity);

        $ledger = StockLedger::where('product_id', $nasi->id)->where('type', 'opname')->firstOrFail();
        $this->assertSame(-10, $ledger->quantity);
        $this->assertSame(100, $ledger->quantity_before);
        $this->assertSame(90, $ledger->quantity_after);
        $this->assertSame($this->store->id, $ledger->store_id);

        $this->assertSame(0, StockLedger::where('product_id', $teh->id)->where('type', 'opname')->count());
    }

    public function test_stock_opname_ignores_products_of_other_stores(): void
    {
        $otherStore = \App\Models\Store::create(['name' => 'Toko Lain', 'slug' => 'toko-lain', 'settings' => []]);
        $foreign = Product::create(['store_id' => $otherStore->id, 'name' => 'Barang Asing', 'price' => 1000, 'stock_quantity' => 5]);

        $this->actingAs($this->owner)->post('/stock-opname', [
            'items' => [['product_id' => $foreign->id, 'actual_quantity' => 0]],
        ])->assertRedirect();

        $this->assertSame(5, $foreign->fresh()->stock_quantity);
    }

    public function test_manual_stock_out_cannot_go_below_zero(): void
    {
        $teh = $this->product('Es Teh Manis');
        $teh->update(['stock_quantity' => 5]);

        $this->actingAs($this->owner)->post("/products/{$teh->id}/adjust-stock", ['quantity' => 6, 'type' => 'out'])
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame(5, $teh->fresh()->stock_quantity);

        $this->actingAs($this->owner)->post("/products/{$teh->id}/adjust-stock", ['quantity' => 5, 'type' => 'out'])
            ->assertSessionHas('success');
        $this->assertSame(0, $teh->fresh()->stock_quantity);
    }

    public function test_purchase_order_lifecycle_books_stock_and_cost_exactly_once(): void
    {
        $supplier = $this->supplier();
        $teh = $this->product('Es Teh Manis');
        $before = $teh->stock_quantity;
        $oldCost = (float) $teh->cost_price;
        $expectedCost = round((($before * $oldCost) + (50 * 2500)) / ($before + 50), 2);

        $this->actingAs($this->owner)->post('/purchase-orders', [
            'supplier_id' => $supplier->id,
            'expected_date' => now()->addDays(3)->toDateString(),
            'items' => [['product_id' => $teh->id, 'quantity' => 50, 'unit_price' => 2500]],
        ])->assertRedirect()->assertSessionHas('success');

        $po = PurchaseOrder::with('items')->firstOrFail();
        $this->assertSame('pending', $po->status);
        $this->assertEquals(125000, $po->total);
        $this->assertEquals(2500, $po->items->first()->unit_price);

        $this->actingAs($this->owner)->post("/purchase-orders/{$po->id}/status", ['status' => 'ordered'])->assertSessionHas('success');
        $this->assertSame('ordered', $po->fresh()->status);

        $this->actingAs($this->owner)->post("/purchase-orders/{$po->id}/receive")->assertSessionHas('success');

        $po->refresh();
        $this->assertSame('received', $po->status);
        $this->assertNotNull($po->received_date);
        $this->assertSame($before + 50, $teh->fresh()->stock_quantity);
        $this->assertEquals($expectedCost, (float) $teh->fresh()->cost_price);
        $this->assertSame(1, StockLedger::where('product_id', $teh->id)->where('type', 'in')->where('reference_type', 'purchase_order')->count());

        // Receiving twice is rejected and does not double-book
        $this->actingAs($this->owner)->post("/purchase-orders/{$po->id}/receive")->assertSessionHas('error');
        $this->assertSame($before + 50, $teh->fresh()->stock_quantity);

        // Supplier stats follow the received PO
        $supplier->refresh();
        $this->assertSame(1, $supplier->total_orders);
        $this->assertEquals(125000, $supplier->total_value);
    }

    public function test_setting_a_po_to_received_through_status_also_books_stock(): void
    {
        $supplier = $this->supplier();
        $teh = $this->product('Es Teh Manis');
        $before = $teh->stock_quantity;
        $oldCost = (float) $teh->cost_price;
        $expectedCost = round((($before * $oldCost) + (50 * 2500)) / ($before + 50), 2);

        $this->actingAs($this->owner)->post('/purchase-orders', [
            'supplier_id' => $supplier->id,
            'expected_date' => now()->toDateString(),
            'items' => [['product_id' => $teh->id, 'quantity' => 10, 'unit_price' => 1000]],
        ]);
        $po = PurchaseOrder::firstOrFail();

        $this->actingAs($this->owner)->post("/purchase-orders/{$po->id}/status", ['status' => 'received']);

        $this->assertSame('received', $po->fresh()->status);
        $this->assertSame($before + 10, $teh->fresh()->stock_quantity);
    }

    public function test_supplier_can_be_deactivated_and_reactivated(): void
    {
        $supplier = $this->supplier();

        $this->actingAs($this->owner)->put("/suppliers/{$supplier->id}", [
            'name' => $supplier->name, 'contact_person' => 'Budi', 'phone' => '021-123', 'status' => 'inactive',
        ])->assertRedirect();

        $supplier->refresh();
        $this->assertSame('inactive', $supplier->status);
        $this->assertFalse($supplier->is_active);

        // Inactive suppliers are not offered when creating a PO
        $this->actingAs($this->owner)->get('/purchase-orders')
            ->assertInertia(fn ($page) => $page->component('PurchaseOrders/Index')->has('suppliers', 0));

        $this->actingAs($this->owner)->put("/suppliers/{$supplier->id}", [
            'name' => $supplier->name, 'contact_person' => 'Budi', 'phone' => '021-123', 'status' => 'active',
        ]);
        $this->assertTrue($supplier->fresh()->is_active);
    }

    public function test_supplier_with_open_purchase_orders_cannot_be_deleted(): void
    {
        $supplier = $this->supplier();
        PurchaseOrder::create([
            'store_id' => $this->store->id, 'supplier_id' => $supplier->id, 'user_id' => $this->owner->id,
            'po_number' => 'PO-X', 'status' => 'ordered', 'order_date' => today(), 'total' => 1,
        ]);

        $this->actingAs($this->owner)->delete("/suppliers/{$supplier->id}")->assertSessionHas('error');
        $this->assertNotNull(Supplier::find($supplier->id));
    }

    public function test_product_slug_is_unique_per_store_when_names_collide(): void
    {
        $this->actingAs($this->owner)->post('/products', ['name' => 'Es Teh Manis', 'price' => 6000, 'unit' => 'gelas'])->assertRedirect();
        $this->actingAs($this->owner)->post('/products', ['name' => 'Es Teh Manis', 'price' => 7000, 'unit' => 'gelas'])->assertRedirect();

        $slugs = Product::where('name', 'Es Teh Manis')->pluck('slug')->all();
        $this->assertCount(3, array_unique($slugs));
    }

    public function test_category_names_can_repeat_without_a_server_error(): void
    {
        $this->actingAs($this->owner)->post('/categories', ['name' => 'Makanan'])->assertRedirect();
        $this->assertDatabaseHas('categories', ['slug' => 'makanan-2']);
    }

    public function test_categories_can_be_reordered_toggled_and_legacy_form_urls_redirect(): void
    {
        $a = Category::create(['store_id' => $this->store->id, 'name' => 'Aaa', 'slug' => 'aaa', 'position' => 1, 'is_active' => true]);
        $b = Category::create(['store_id' => $this->store->id, 'name' => 'Bbb', 'slug' => 'bbb', 'position' => 2, 'is_active' => true]);

        $this->actingAs($this->owner)->post('/categories/reorder', ['ids' => [$b->id, $a->id]])->assertRedirect();
        $this->assertSame(1, $b->fresh()->position);
        $this->assertSame(2, $a->fresh()->position);

        $this->actingAs($this->owner)->post("/categories/{$a->id}/toggle")->assertRedirect();
        $this->assertFalse((bool) $a->fresh()->is_active);

        $this->actingAs($this->owner)->get('/categories/create')->assertRedirect('/categories?new=1');
        $this->actingAs($this->owner)->get("/categories/{$a->id}/edit")->assertRedirect("/categories?edit={$a->id}");
    }

    public function test_category_parent_must_belong_to_the_same_store(): void
    {
        $other = \App\Models\Store::create(['name' => 'Other', 'slug' => 'other']);
        $foreign = Category::create(['store_id' => $other->id, 'name' => 'Foreign', 'slug' => 'foreign', 'position' => 1, 'is_active' => true]);

        $this->actingAs($this->owner)->post('/categories', ['name' => 'Child', 'parent_id' => $foreign->id])
            ->assertSessionHasErrors('parent_id');
    }
}
