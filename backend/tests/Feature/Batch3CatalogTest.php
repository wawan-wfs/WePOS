<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Services\MobileTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class Batch3CatalogTest extends TestCase
{
    use PosFixtures,RefreshDatabase;
    protected function setUp(): void{parent::setUp();$this->bootPos();}
    private function api($user,string $method,string $path,array $data=[])
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        return $this->json($method,'/api/v1'.$path,$data,['Authorization'=>'Bearer '.app(MobileTokens::class)->issue($user)]);
    }
    private function fields(): array
    {
        return ['name'=>'Batch3 fixture','sku'=>'BATCH3-SKU','barcode'=>null,'category_id'=>null,
            'price'=>10000,'unit'=>'pcs','low_stock_threshold'=>5];
    }
    public function test_catalog_default_off_permission_and_revision_conflict(): void
    {
        $path='/catalog-admin/products';
        $this->api($this->owner,'POST',$path,$this->fields())->assertForbidden();
        config(['mobile_checkout.catalog_admin_enabled'=>true]);
        $this->api($this->cashier,'POST',$path,$this->fields())->assertForbidden();
        $p=$this->api($this->owner,'POST',$path,$this->fields())->assertCreated()->json('product');
        $this->api($this->owner,'POST',$path,$this->fields())->assertConflict();
        $edit=array_replace($this->fields(),['price'=>12000,'revision'=>$p['revision']]);
        $updated=$this->api($this->owner,'PUT',$path.'/'.$p['id'],$edit)->assertOk()->json('product');
        $this->api($this->owner,'PUT',$path.'/'.$p['id'],$edit)->assertConflict();
        $this->api($this->owner,'POST',$path.'/'.$p['id'].'/archive',['revision'=>$updated['revision']])->assertOk()
            ->assertJsonPath('product.is_active',false);
        $this->assertDatabaseHas('products',['id'=>$p['id'],'price'=>12000,'stock_quantity'=>0,'is_active'=>false]);
    }
    public function test_foreign_category_and_product_rejected(): void
    {
        config(['mobile_checkout.catalog_admin_enabled'=>true]);
        $other=Store::create(['name'=>'Foreign catalog','slug'=>'batch3-foreign']);
        $category=Category::create(['store_id'=>$other->id,'name'=>'Foreign category','is_active'=>true]);
        $p=Product::create(['store_id'=>$other->id,'name'=>'Foreign catalog item','price'=>1000]);
        $path='/catalog-admin/products';
        $this->api($this->owner,'POST',$path,array_replace($this->fields(),['category_id'=>$category->id]))->assertUnprocessable();
        $this->api($this->owner,'PUT',$path.'/'.$p->id,$this->fields()+['revision'=>str_repeat('a',64)])->assertNotFound();
    }
    public function test_web_initial_stock_only_booked_once(): void
    {
        $this->actingAs($this->owner)->post('/products',$this->fields()+['stock_quantity'=>7,'track_stock'=>true])->assertRedirect();
        $p=Product::where('store_id',$this->store->id)->where('sku','BATCH3-SKU')->firstOrFail();
        $this->assertEquals(7,$p->stock_quantity);
        $this->assertDatabaseHas('stock_ledgers',['product_id'=>$p->id,'quantity'=>7,'quantity_before'=>0,'quantity_after'=>7]);
    }
}
