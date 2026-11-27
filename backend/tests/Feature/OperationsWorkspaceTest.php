<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\MobileTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class OperationsWorkspaceTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    private function mobile(User $user, string $method, string $path, array $data = [])
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        return $this->json($method,'/api/v1/workspace'.$path,$data,[
            'Authorization'=>'Bearer '.app(MobileTokens::class)->issue($user),
        ]);
    }

    public function test_catalog_quote_never_writes_financial_records(): void
    {
        $p = Product::create(['store_id'=>$this->store->id,'name'=>'Workspace fixture',
            'price'=>10000,'track_stock'=>true,'stock_quantity'=>10,'is_active'=>true]);
        $voucher = $this->voucher(['value'=>10,'usage_limit'=>1]);
        $this->mobile($this->cashier,'POST','/quote',['items'=>[$this->line($p,2)],'discount_id'=>$voucher->id])
            ->assertOk()->assertJsonPath('preview_only',true)->assertJsonPath('stock_reserved',false)
            ->assertJsonPath('quote.total',18000);
        $this->assertDatabaseCount('orders',0);
        $this->assertDatabaseCount('payments',0);
        $this->assertEquals(10,$p->fresh()->stock_quantity);
        $this->assertEquals(0,$voucher->fresh()->usage_count);
    }

    public function test_workspace_permission_and_tenant_are_server_controlled(): void
    {
        $p = Product::create(['store_id'=>$this->store->id,'name'=>'Workspace local fixture',
            'price'=>10000,'stock_quantity'=>5,'track_stock'=>true,'is_active'=>true]);
        $foreign=Store::create(['name'=>'Other workspace','slug'=>'workspace-other']);
        Product::create(['store_id'=>$foreign->id,'name'=>'Workspace foreign fixture',
            'price'=>10000,'stock_quantity'=>2,'track_stock'=>true,'is_active'=>true]);
        $user=User::factory()->create(['store_id'=>$this->store->id]);
        $user->givePermissionTo(Permission::findByName('view_inventory','web'));
        $this->mobile($user,'GET','')->assertOk()->assertJsonPath('modules',['inventory','movements'])
            ->assertJsonPath('can_plan',false);
        $this->mobile($user,'GET','/inventory?q=Workspace')->assertOk()->assertJsonCount(1,'data')
            ->assertJsonPath('data.0.id',$p->id)->assertJsonMissingPath('data.0.cost_price');
        $this->mobile($user,'GET','/orders')->assertForbidden();
        $this->mobile($user,'POST','/quote',['items'=>[$this->line($p)]])->assertForbidden();
    }

    public function test_quote_rejects_client_price_and_foreign_product(): void
    {
        $foreign=Store::create(['name'=>'Other quote','slug'=>'workspace-foreign-quote']);
        $p=Product::create(['store_id'=>$foreign->id,'name'=>'Foreign product','price'=>10000,'is_active'=>true]);
        $this->mobile($this->cashier,'POST','/quote',['items'=>[$this->line($p,1,['price'=>1])]])->assertUnprocessable();
        $this->mobile($this->cashier,'POST','/quote',['items'=>[$this->line($p)]])->assertUnprocessable();
        $this->assertDatabaseCount('orders',0);
    }

    public function test_export_checks_module_permission_and_returns_csv(): void
    {
        $user=User::factory()->create(['store_id'=>$this->store->id]);
        $user->givePermissionTo(Permission::findByName('view_inventory','web'));
        $this->actingAs($user)->get('/operations/export?module=orders')->assertForbidden();
        $this->actingAs($user)->get('/operations/export?module=inventory')->assertOk()
            ->assertHeader('content-type','text/csv; charset=UTF-8');
    }

    public function test_shift_visibility_remains_operator_scoped(): void
    {
        $own=$this->openShift($this->cashier);
        $this->openShift($this->manager);
        $this->mobile($this->cashier,'GET','/shifts')->assertOk()->assertJsonCount(1,'data')
            ->assertJsonPath('data.0.id',$own->id);
    }
}
