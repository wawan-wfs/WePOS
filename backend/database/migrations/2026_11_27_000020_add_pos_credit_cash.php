<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration{
    public function up(): void{
        Schema::table('finance_authorizations',function(Blueprint $t){
            $t->unsignedBigInteger('credit_cash_minor')->nullable();$t->unsignedBigInteger('credit_shift_id')->nullable();
        });
        Schema::table('pos_credit_accounts',fn(Blueprint $t)=>$t->unsignedBigInteger('deposit_minor')->default(0));
        Schema::create('pos_credit_cash_movements',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('entry_id')->unique();
            $t->unsignedBigInteger('shift_id');$t->unsignedBigInteger('cash_log_id')->unique();
            $t->unsignedBigInteger('operator_id');$t->bigInteger('signed_minor');$t->timestamp('created_at');
            $t->index(['store_id','shift_id']);
        });
    }
    public function down(): void{
        if(DB::table('pos_credit_cash_movements')->exists()||DB::table('finance_authorizations')->whereNotNull('credit_shift_id')->exists()||
            DB::table('pos_credit_accounts')->where('deposit_minor','>',0)->exists())throw new \RuntimeException('Cash credit evidence retained.');
        Schema::dropIfExists('pos_credit_cash_movements');
        Schema::table('pos_credit_accounts',fn(Blueprint $t)=>$t->dropColumn('deposit_minor'));
        Schema::table('finance_authorizations',fn(Blueprint $t)=>$t->dropColumn(['credit_cash_minor','credit_shift_id']));
    }
};
