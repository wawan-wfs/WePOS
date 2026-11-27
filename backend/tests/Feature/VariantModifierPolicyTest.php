<?php
namespace Tests\Feature;

use App\Services\VariantModifierPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

final class VariantModifierPolicyTest extends TestCase
{
    use PosFixtures,RefreshDatabase;
    public function test_explicit_empty_variant_blocks_product_options_and_missing_variant(): void
    {
        $this->bootPos();$p=$this->product('Nasi Goreng Special');
        $p->update(['has_variants'=>true]);
        $v=$p->variants()->create(['name'=>'Plain','price'=>'25000.00','stock_quantity'=>0,'is_active'=>true]);
        config(['mobile_checkout.variant_modifier_enabled'=>true]);
        $path='/products/'.$p->id.'/variants/'.$v->id.'/modifier-policy';
        $data=['inherit'=>false,'group_ids'=>[],'revision'=>VariantModifierPolicy::revision(null)];
        $this->actingAs($this->cashier)->putJson($path,$data)->assertForbidden();
        $this->actingAs($this->owner)->putJson($path,$data)->assertOk()->assertJsonPath('modifier_group_ids',[]);
        $this->actingAs($this->owner)->putJson($path,$data)->assertConflict();
        $this->openShift($this->cashier);
        $this->createOrder($this->cashier,[$this->line($p)])->assertConflict();
        $this->createOrder($this->cashier,[$this->line($p,1,['variant_id'=>$v->id])])->assertOk();
        config(['mobile_checkout.variant_modifier_enabled'=>false]);
        $this->createOrder($this->cashier,[$this->line($p)])->assertConflict();
    }
}
