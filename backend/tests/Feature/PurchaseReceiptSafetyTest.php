<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Store;
use App\Models\Supplier;
use App\Services\OrderException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class PurchaseReceiptSafetyTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    private function fixture(): array
    {
        $supplier = Supplier::create(['store_id'=>$this->store->id,'name'=>'Receipt safety','status'=>'active']);
        $p = Product::create(['store_id'=>$this->store->id,'name'=>'Receipt item','price'=>10000,
            'track_stock'=>true,'stock_quantity'=>10,'is_active'=>true]);
        $po = PurchaseOrder::create(['store_id'=>$this->store->id,'supplier_id'=>$supplier->id,
            'user_id'=>$this->owner->id,'po_number'=>'SAFETY-PO-1','status'=>'ordered','order_date'=>now(),
            'expected_date'=>now(),'total'=>20000]);
        $po->items()->create(['product_id'=>$p->id,'quantity'=>2,'unit_price'=>10000,'received_quantity'=>0]);
        return [$po,$p];
    }

    public function test_stale_po_instance_cannot_receive_twice(): void
    {
        [$po,$p]=$this->fixture();
        $stale=PurchaseOrder::findOrFail($po->id);
        $this->assertTrue($po->markReceived($this->owner->id));
        $this->assertFalse($stale->markReceived($this->owner->id));
        $this->assertEquals(12,$p->fresh()->stock_quantity);
        $this->assertDatabaseCount('stock_ledgers',1);
        $this->assertDatabaseHas('stock_ledgers',['reference_type'=>'purchase_order','reference_id'=>$po->id,'quantity'=>2]);
    }

    public function test_foreign_product_rolls_back_all_received_lines_and_status(): void
    {
        [$po,$p]=$this->fixture();
        $other=Store::create(['name'=>'Other PO store','slug'=>'po-safety-other']);
        $foreign=Product::create(['store_id'=>$other->id,'name'=>'Other item','price'=>10000,'track_stock'=>true,'stock_quantity'=>7]);
        $po->items()->create(['product_id'=>$foreign->id,'quantity'=>1,'unit_price'=>10000]);
        try {
            $po->markReceived($this->owner->id);
            $this->fail('Foreign product accepted.');
        } catch (OrderException $e) {
            $this->assertSame(409,$e->status);
        }
        $this->assertSame('ordered',$po->fresh()->status);
        $this->assertEquals(10,$p->fresh()->stock_quantity);
        $this->assertEquals(7,$foreign->fresh()->stock_quantity);
        $this->assertDatabaseCount('stock_ledgers',0);
    }
}
