<?php
namespace Tests\Feature;

use App\Models\StockLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

final class FinanceEvidencePilotTest extends TestCase
{
    use PosFixtures,RefreshDatabase;
    protected function setUp(): void{parent::setUp();$this->bootPos();}

    public function test_default_off_and_original_reversal_after_flag_disabled(): void
    {
        $p=$this->product('Nasi Goreng Special');$this->openShift($this->cashier);
        $this->sale($this->cashier,[$this->line($p)]);
        $this->assertDatabaseCount('accounting_entries',0);
        config(['mobile_checkout.accounting_journal_enabled'=>true]);
        $id=$this->sale($this->cashier,[$this->line($p)]);
        $e=DB::table('accounting_entries')->where('order_id',$id)->first();
        $this->assertDatabaseHas('accounting_lines',['entry_id'=>$e->id,'account'=>'cash','debit'=>2500000,'credit'=>0]);
        config(['mobile_checkout.accounting_journal_enabled'=>false]);
        $this->actingAs($this->owner)->postJson('/pos/orders/'.$id.'/refund',['reason'=>'Original refund'])->assertOk();
        $r=DB::table('accounting_entries')->where('order_id',$id)->where('kind','reversal')->first();
        $this->assertEquals($e->id,$r->reverses_id);
        $this->assertDatabaseHas('accounting_lines',['entry_id'=>$r->id,'account'=>'cash','debit'=>0,'credit'=>2500000]);
    }

    public function test_cost_authorization_requires_distinct_owner_and_no_historical_backfill(): void
    {
        $p=$this->product('Nasi Goreng Special');$this->openShift($this->cashier);
        $old=$this->sale($this->cashier,[$this->line($p)]);
        config(['mobile_checkout.standard_cost_enabled'=>true]);
        $this->manager->givePermissionTo(['view_finance','manage_expenses']);
        $payload=['request_key'=>(string)Str::uuid(),'kind'=>'standard_cost','subject_id'=>$p->id,'variant_key'=>0,
            'amount'=>'123.45','document_ref'=>'COST-2026-01','document_sha256'=>str_repeat('a',64),'reason'=>'Approved standard basis'];
        $path='/operations/finance-evidence';
        $d=$this->actingAs($this->manager)->postJson($path,$payload)->assertOk()->json('id');
        $this->actingAs($this->manager)->postJson($path,$payload)->assertOk()->assertJsonPath('id',$d);
        $decision=['decision'=>'approve','reason'=>'Reviewed document'];
        $this->actingAs($this->manager)->postJson($path.'/'.$d.'/decision',$decision)->assertForbidden();
        $this->actingAs($this->owner)->postJson($path.'/'.$d.'/decision',$decision)->assertOk()->assertJsonPath('state','approved');
        $id=$this->sale($this->cashier,[$this->line($p,2)]);
        $this->assertDatabaseMissing('standard_cost_snapshots',['order_id'=>$old]);
        $this->assertDatabaseHas('standard_cost_snapshots',['order_id'=>$id,'kind'=>'sale','quantity'=>2,'unit_minor'=>12345,'value_minor'=>24690]);
        config(['mobile_checkout.standard_cost_enabled'=>false]);
        $this->actingAs($this->owner)->postJson('/pos/orders/'.$id.'/refund',['reason'=>'Original refund'])->assertOk();
        $this->assertDatabaseHas('standard_cost_snapshots',['order_id'=>$id,'kind'=>'reversal','quantity'=>2,'unit_minor'=>12345,'value_minor'=>24690]);
    }
}
