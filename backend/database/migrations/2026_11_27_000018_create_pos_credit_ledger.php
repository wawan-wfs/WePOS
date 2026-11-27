<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
    public function up(): void{
        Schema::table('orders',fn(Blueprint $t)=>$t->string('credit_state',16)->nullable());
        Schema::create('pos_credit_accounts',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('order_id')->unique();$t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('authorization_id')->unique();$t->unsignedBigInteger('amount_minor');$t->date('due_date');$t->string('source_digest',64);
            $t->timestamp('created_at');$t->index(['store_id','customer_id','id']);
        });
        Schema::create('pos_credit_entries',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('account_id');$t->unsignedBigInteger('authorization_id')->unique();
            $t->unsignedBigInteger('actor_id');$t->string('kind',24);$t->unsignedBigInteger('amount_minor');$t->unsignedBigInteger('reverses_id')->nullable()->unique();
            $t->text('lines');$t->string('digest',64);$t->timestamp('created_at');$t->index(['store_id','account_id','id']);
        });
    }
    public function down(): void{
        if(DB::table('pos_credit_accounts')->exists()||DB::table('pos_credit_entries')->exists()||DB::table('orders')->whereNotNull('credit_state')->exists()||
            DB::table('finance_authorizations')->whereIn('kind',['pos_credit_issue','pos_credit_collection','pos_credit_reverse','pos_credit_void'])->exists())throw new \RuntimeException('POS credit evidence retained.');
        Schema::dropIfExists('pos_credit_entries');Schema::dropIfExists('pos_credit_accounts');Schema::table('orders',fn(Blueprint $t)=>$t->dropColumn('credit_state'));
    }
};
