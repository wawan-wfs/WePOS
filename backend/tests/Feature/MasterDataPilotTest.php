<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Services\MobileTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class MasterDataPilotTest extends TestCase
{
    use PosFixtures,RefreshDatabase;
    protected function setUp(): void{parent::setUp();$this->bootPos();}
    private function api($user,string $method,string $path,array $data=[])
    {
        $this->app['auth']->forgetGuards();$this->app['auth']->shouldUse('web');
        return $this->json($method,'/api/v1/master-data/'.$path,$data,
            ['Authorization'=>'Bearer '.app(MobileTokens::class)->issue($user)]);
    }
    private function category(string $name,?int $parent=null): array
    {return ['name'=>$name,'parent_id'=>$parent,'description'=>null,'position'=>0,'is_active'=>true];}
    public function test_master_permissions_flag_and_category_cycle(): void
    {
        $this->api($this->owner,'POST','categories',$this->category('A'))->assertForbidden();
        config(['mobile_checkout.catalog_admin_enabled'=>true]);
        $this->api($this->cashier,'POST','categories',$this->category('A'))->assertForbidden();
        $a=$this->api($this->owner,'POST','categories',$this->category('A'))->assertCreated()->json('record');
        $b=$this->api($this->owner,'POST','categories',$this->category('B',$a['id']))->assertCreated()->json('record');
        $this->api($this->owner,'PUT','categories/'.$a['id'],$this->category('A',$b['id'])+['revision'=>$a['revision']])->assertUnprocessable();
        $this->api($this->owner,'POST','categories/'.$a['id'].'/state',['active'=>false,'revision'=>$a['revision']])->assertConflict();
        $this->assertNull(Category::findOrFail($a['id'])->parent_id);
    }
    public function test_master_revision_blocks_overwrite_and_cashier_cannot_administer_vouchers(): void
    {
        config(['mobile_checkout.catalog_admin_enabled'=>true]);
        $a=$this->api($this->owner,'POST','categories',$this->category('Revision A'))->assertCreated()->json('record');
        $data=$this->category('Revision B')+['revision'=>$a['revision']];
        $this->api($this->owner,'PUT','categories/'.$a['id'],$data)->assertOk();
        $this->api($this->owner,'PUT','categories/'.$a['id'],$data)->assertConflict();
        $this->api($this->cashier,'GET','vouchers')->assertForbidden();
    }
}
