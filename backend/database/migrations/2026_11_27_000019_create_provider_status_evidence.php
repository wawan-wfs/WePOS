<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
    public function up(): void{
        Schema::create('provider_status_evidence',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('collection_entry_id')->unique();
            $t->unsignedBigInteger('actor_id');$t->string('provider',20);$t->string('environment',16);
            $t->string('merchant_id',80);$t->string('provider_order_id',80);$t->string('provider_transaction_id',100);
            $t->unsignedBigInteger('amount_minor');$t->string('currency',3);$t->string('transaction_status',24);
            $t->string('settlement_time',40);$t->string('response_digest',64);$t->timestamp('created_at');
            $t->unique(['provider','environment','merchant_id','provider_transaction_id'],'provider_tx_unique');
            $t->unique(['provider','environment','merchant_id','provider_order_id'],'provider_order_unique');
            $t->index(['store_id','id']);
        });
    }
    public function down(): void{
        if(DB::table('provider_status_evidence')->exists())throw new \RuntimeException('Provider evidence retained.');
        Schema::dropIfExists('provider_status_evidence');
    }
};
