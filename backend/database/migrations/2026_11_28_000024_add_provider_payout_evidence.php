<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration{
    public function up(): void{
        Schema::table('finance_authorizations',function(Blueprint $t){$t->unsignedBigInteger('payout_net_minor')->nullable();$t->unsignedBigInteger('payout_fee_minor')->nullable();});
        Schema::create('provider_payout_entries',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('authorization_id')->unique();$t->unsignedBigInteger('actor_id');
            $t->unsignedBigInteger('evidence_id');$t->unsignedBigInteger('collection_entry_id');$t->string('kind',20);
            $t->unsignedBigInteger('reverses_id')->nullable()->unique();$t->unsignedBigInteger('amount_minor');$t->text('lines');$t->string('digest',64);$t->timestamp('created_at');
            $t->unique(['store_id','evidence_id','kind']);$t->index(['store_id','collection_entry_id']);
        });
    }
    public function down(): void{
        if(DB::table('provider_payout_entries')->exists()||DB::table('finance_authorizations')->whereNotNull('payout_net_minor')->exists())throw new \RuntimeException('Retain payout evidence.');
        Schema::dropIfExists('provider_payout_entries');
        Schema::table('finance_authorizations',fn(Blueprint $t)=>$t->dropColumn(['payout_net_minor','payout_fee_minor']));
    }
};
