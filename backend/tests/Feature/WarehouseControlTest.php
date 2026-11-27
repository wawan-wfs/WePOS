<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\MobileTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class WarehouseControlTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    private function read(User $u,string $path)
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        return $this->getJson('/api/v1/warehouse-control'.$path,[
            'Authorization'=>'Bearer '.app(MobileTokens::class)->issue($u),
        ]);
    }

    public function test_only_inventory_roles_can_list_modules(): void
    {
        $u=$this->owner;
        $this->read($u,'')->assertOk()->assertJsonPath('read_only',true)
            ->assertJsonPath('modules',['locations','inbound','stock']);
        $u->syncRoles([]);
        $u->syncPermissions([]);
        $this->read($u->fresh(),'')->assertForbidden();
        $this->read($u->fresh(),'/stock')->assertForbidden();
    }

    public function test_inventory_only_operator_cannot_read_purchase_details(): void
    {
        $u=$this->cashier;
        $u->syncRoles([]);
        $u->syncPermissions(['view_inventory']);
        $this->read($u->fresh(),'')->assertOk()->assertJsonPath('modules',['locations','stock']);
        $this->read($u->fresh(),'/inbound')->assertForbidden();
        $this->read($u->fresh(),'/inbound-lines?id=1')->assertForbidden();
    }

    public function test_stock_report_scoped_and_does_not_book_stock(): void
    {
        $other=Store::create(['name'=>'Warehouse control foreign','slug'=>'warehouse-control-foreign']);
        Product::create(['store_id'=>$other->id,'name'=>'Foreign warehouse test','price'=>1000,'track_stock'=>true,'stock_quantity'=>99]);
        $p=Product::create(['store_id'=>$this->store->id,'name'=>'Warehouse control local','price'=>1000,'track_stock'=>true,'stock_quantity'=>4]);
        $before=DB::table('stock_ledgers')->count();
        $this->read($this->owner,'/stock?q=Warehouse%20control%20local')
            ->assertOk()->assertJsonPath('read_only',true)->assertJsonPath('location_balances_available',false)
            ->assertJsonPath('rows.0.id',$p->id)->assertJsonPath('rows.0.evidence','no_ledger');
        $this->read($this->owner,'/stock?q=Foreign%20warehouse%20test')->assertOk()->assertJsonCount(0,'rows');
        $this->assertEquals(4,$p->fresh()->stock_quantity);
        $this->assertSame($before,DB::table('stock_ledgers')->count());
    }

    public function test_foreign_ledger_detail_is_not_found(): void
    {
        $other=Store::create(['name'=>'Ledger foreign','slug'=>'ledger-foreign']);
        $p=Product::create(['store_id'=>$other->id,'name'=>'Foreign ledger item','price'=>1000]);
        $this->read($this->owner,'/ledger?id='.$p->id)->assertNotFound();
        $this->read($this->owner,'/stock?page=1001')->assertUnprocessable();
        $this->read($this->owner,'/unsupported')->assertNotFound();
    }
}
