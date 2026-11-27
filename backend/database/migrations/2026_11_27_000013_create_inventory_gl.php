<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration{
    public function up(): void{
        Schema::table('finance_authorizations',function(Blueprint $t){
            $t->string('valuation_method',24)->nullable();$t->string('source_digest',64)->nullable();
        });
        Schema::create('inventory_gl_profiles',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('product_id');$t->unsignedBigInteger('variant_key');
            $t->unsignedBigInteger('authorization_id')->unique();$t->unsignedBigInteger('anchor_ledger_id');
            $t->unsignedInteger('opening_stock');$t->unsignedBigInteger('opening_minor');
            $t->string('method',24);$t->string('opening_digest',64);$t->timestamp('created_at');
            $t->unique(['store_id','product_id','variant_key'],'inventory_gl_scope');
        });
        Schema::create('inventory_gl_entries',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('profile_id');
            $t->unsignedBigInteger('stock_ledger_id');$t->unsignedBigInteger('actor_id');
            $t->string('kind',24);$t->unsignedBigInteger('amount_minor');$t->unsignedInteger('stock_after');
            $t->unsignedBigInteger('value_after');$t->text('lines');$t->string('digest',64);
            $t->timestamp('created_at');$t->unique(['profile_id','stock_ledger_id']);$t->index(['store_id','created_at']);
        });
    }
    public function down(): void{
        if(DB::table('inventory_gl_profiles')->exists()||DB::table('inventory_gl_entries')->exists()||
            DB::table('finance_authorizations')->where('kind','inventory_opening')->exists())throw new \RuntimeException('Inventory GL evidence retained.');
        Schema::dropIfExists('inventory_gl_entries');Schema::dropIfExists('inventory_gl_profiles');
        Schema::table('finance_authorizations',fn(Blueprint $t)=>$t->dropColumn(['valuation_method','source_digest']));
    }
};
