<?php

namespace Tests\Feature;

use App\Models\{Store,User,Warehouse};
use App\Services\MobileTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class WarehouseRegistryTest extends TestCase
{
    use PosFixtures,RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();$this->bootPos();
    }
    private function api(User $u,string $method,string $path,array $data=[])
    {
        $this->app['auth']->forgetGuards();$this->app['auth']->shouldUse('web');
        return $this->json($method,'/api/v1/warehouse-registry'.$path,$data,
            ['Authorization'=>'Bearer '.app(MobileTokens::class)->issue($u)]);
    }
    private function fields(string $code='QA-01'): array
    {
        return ['name'=>'QA warehouse','code'=>$code,'address'=>'Fixture address'];
    }
    public function test_default_off_and_permission(): void
    {
        $this->api($this->owner,'GET','')->assertOk()->assertJsonPath('writes_enabled',false);
        $this->api($this->owner,'POST','',$this->fields())->assertForbidden();
        config(['mobile_checkout.warehouse_registry_enabled'=>true]);
        $this->cashier->syncRoles([]);$this->cashier->syncPermissions(['view_inventory']);
        $this->api($this->cashier->fresh(),'POST','',$this->fields())->assertForbidden();
        $this->api($this->cashier->fresh(),'GET','')->assertForbidden();
    }
    public function test_metadata_lifecycle_and_revision(): void
    {
        config(['mobile_checkout.warehouse_registry_enabled'=>true]);
        $count=DB::table('stock_ledgers')->count();
        $r=$this->api($this->owner,'POST','',$this->fields('qa-01'))->assertCreated()->json('record');
        $this->assertSame('QA-01',$r['code']);$this->assertFalse($r['is_default']);
        $this->api($this->owner,'POST','',$this->fields())->assertConflict();
        $next=$this->api($this->owner,'PUT','/'.$r['id'],array_replace($this->fields(),['name'=>'Updated','revision'=>$r['revision']]))->assertOk()->json('record');
        $this->api($this->owner,'PUT','/'.$r['id'],$this->fields()+['revision'=>$r['revision']])->assertConflict();
        $archived=$this->api($this->owner,'POST','/'.$r['id'].'/state',['active'=>false,'revision'=>$next['revision']])->assertOk()->json('record');
        $this->assertFalse($archived['is_active']);
        $this->api($this->owner,'POST','/'.$r['id'].'/state',['active'=>true,'revision'=>$archived['revision']])->assertOk()->assertJsonPath('record.is_active',true);
        $this->assertSame($count,DB::table('stock_ledgers')->count());
    }
    public function test_default_location_cannot_be_archived(): void
    {
        config(['mobile_checkout.warehouse_registry_enabled'=>true]);
        $w=new Warehouse($this->fields('DEFAULT-QA'));$w->store_id=$this->store->id;$w->is_default=true;$w->is_active=true;$w->save();
        $r=$this->api($this->owner,'GET','?q=DEFAULT-QA')->assertOk()->json('rows.0');
        $this->api($this->owner,'POST','/'.$w->id.'/state',['active'=>false,'revision'=>$r['revision']])->assertConflict();
        $this->assertTrue($w->fresh()->is_active);
    }
    public function test_foreign_location_hidden_and_cannot_be_edited(): void
    {
        config(['mobile_checkout.warehouse_registry_enabled'=>true]);
        $other=Store::create(['name'=>'Warehouse registry other','slug'=>'registry-other']);
        $w=new Warehouse($this->fields('FOREIGN-QA'));$w->store_id=$other->id;$w->is_active=true;$w->is_default=false;$w->save();
        $this->api($this->owner,'GET','?q=FOREIGN-QA')->assertOk()->assertJsonCount(0,'rows');
        $this->api($this->owner,'PUT','/'.$w->id,$this->fields()+['revision'=>str_repeat('a',64)])->assertNotFound();
    }
}
