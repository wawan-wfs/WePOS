<?php
namespace Tests\Feature;
use App\Services\MobileTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;
final class JournalRecoveryBatchTest extends TestCase
{
    use PosFixtures,RefreshDatabase;
    public function test_batch_receipts_are_read_only_scoped_and_missing_not_claimed(): void
    {
        $this->bootPos();
        $key=(string)Str::uuid();$missing=(string)Str::uuid();
        $receipt=['request_key'=>$key,'store_id'=>$this->store->id,'user_id'=>$this->owner->id,'operation'=>'abandoned','outcome'=>'abandoned','result'=>null];
        DB::table('mobile_operation_receipts')->insert(['store_id'=>$this->store->id,'user_id'=>$this->owner->id,'request_key'=>$key,
            'operation'=>'abandoned','payload_hash'=>hash('sha256','wepos-operation-abandoned-v1'),'receipt'=>json_encode($receipt),'created_at'=>now()]);
        $this->app['auth']->forgetGuards();$this->app['auth']->shouldUse('web');
        $this->postJson('/api/v1/journal/reconcile',['records'=>[['table'=>'operations','request_key'=>$key],['table'=>'operations','request_key'=>$missing]]],
            ['Authorization'=>'Bearer '.app(MobileTokens::class)->issue($this->owner)])->assertOk()->assertJsonPath('records.0.receipt.outcome','abandoned')
            ->assertJsonPath('records.1.receipt',null)->assertJsonPath('read_only',true);
        $this->assertDatabaseCount('mobile_operation_receipts',1);
        $this->app['auth']->forgetGuards();$this->app['auth']->shouldUse('web');
        $this->postJson('/api/v1/journal/reconcile',['records'=>[['table'=>'operations','request_key'=>$key]]],
            ['Authorization'=>'Bearer '.app(MobileTokens::class)->issue($this->manager)])->assertOk()->assertJsonPath('records.0.receipt',null);
    }
}
