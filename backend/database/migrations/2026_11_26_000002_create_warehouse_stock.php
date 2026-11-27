<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration{
    public function up(): void
    {
        Schema::table('products',fn(Blueprint $t)=>$t->boolean('warehouse_tracking')->default(false));
        Schema::create('warehouse_stock_profiles',function(Blueprint $t){
            $t->unsignedBigInteger('product_id')->primary();$t->unsignedBigInteger('store_id');
            $t->unsignedBigInteger('default_warehouse_id');$t->unsignedBigInteger('user_id');$t->timestamp('created_at');
        });
        Schema::create('warehouse_stock_balances',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('product_id');
            $t->unsignedBigInteger('variant_key')->default(0);$t->unsignedBigInteger('warehouse_id');
            $t->integer('quantity')->default(0);$t->unsignedBigInteger('revision')->default(0);
            $t->unique(['product_id','variant_key','warehouse_id'],'warehouse_stock_scope_unique');
            $t->index(['store_id','warehouse_id','product_id']);
        });
        Schema::create('warehouse_stock_movements',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('product_id');$t->unsignedBigInteger('variant_key');
            $t->unsignedBigInteger('user_id');$t->string('kind',20);$t->integer('quantity');
            $t->unsignedBigInteger('source_id')->nullable();$t->unsignedBigInteger('destination_id')->nullable();
            $t->integer('source_before')->nullable();$t->integer('source_after')->nullable();
            $t->integer('destination_before')->nullable();$t->integer('destination_after')->nullable();
            $t->unsignedBigInteger('source_revision')->nullable();$t->unsignedBigInteger('destination_revision')->nullable();
            $t->unsignedBigInteger('stock_ledger_id')->nullable()->unique();$t->string('reason',255);$t->timestamp('created_at');
            $t->index(['store_id','product_id','variant_key']);
        });
    }
    public function down(): void
    {
        if(DB::table('warehouse_stock_profiles')->exists()||DB::table('warehouse_stock_movements')->exists())
            throw new \RuntimeException('Warehouse allocation evidence cannot be dropped.');
        Schema::dropIfExists('warehouse_stock_movements');Schema::dropIfExists('warehouse_stock_balances');
        Schema::dropIfExists('warehouse_stock_profiles');Schema::table('products',fn(Blueprint $t)=>$t->dropColumn('warehouse_tracking'));
    }
};
