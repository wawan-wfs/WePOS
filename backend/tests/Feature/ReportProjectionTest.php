<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

final class ReportProjectionTest extends TestCase
{
    use PosFixtures,RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    public function test_soft_deleted_paid_order_is_excluded_from_all_report_projections(): void
    {
        $p=Product::create(['store_id'=>$this->store->id,'name'=>'Report projection item',
            'price'=>1000,'stock_quantity'=>20,'track_stock'=>true,'is_active'=>true]);
        $this->openShift($this->cashier);
        $live=$this->sale($this->cashier,[$this->line($p,2)]);
        $removed=$this->sale($this->cashier,[$this->line($p,3)]);
        // Simulate historical legacy soft-delete, not an approved refund or financial correction.
        Order::findOrFail($removed)->delete();
        $remaining=Order::where('store_id',$this->store->id)->revenue()->whereDate('created_at',today());
        $expectedUnits=(int)(clone $remaining)->with('items')->get()->sum(fn($o)=>$o->items->sum('quantity'));
        $expectedRevenue=(float)(clone $remaining)->sum('total');
        $this->actingAs($this->owner)->get('/reports?period=today')->assertOk()->assertInertia(
            fn(Assert $page)=>$page->component('Reports/Index')
                ->where('stats.items_sold',$expectedUnits)
                ->where('stats.revenue',fn($x)=>(float)$x===$expectedRevenue)
                ->where('topProducts',fn($rows)=>collect($rows)->contains(fn($row)=>$row['id']===$p->id&&(int)$row['sold']===2))
        );
        $this->assertNotNull(Order::find($live));
        $this->assertNull(Order::find($removed));
    }

    public function test_role_cards_count_only_users_in_viewing_store(): void
    {
        $other=Store::create(['name'=>'Role projection other store','slug'=>'role-projection-other']);
        $foreign=User::factory()->create(['store_id'=>$other->id,'is_active'=>true]);
        $foreign->assignRole('cashier');
        $local=User::where('store_id',$this->store->id)->role('cashier')->count();
        $this->actingAs($this->owner)->get('/roles')->assertOk()->assertInertia(
            fn(Assert $page)=>$page->component('Roles/Index')
                ->where('roles',fn($rows)=>collect($rows)->contains(fn($row)=>$row['name']==='cashier'&&(int)$row['users_count']===$local))
        );
    }
}
