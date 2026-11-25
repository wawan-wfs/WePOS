<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration{
    public function up(): void
    {
        Schema::table('products',fn(Blueprint $t)=>$t->string('stock_mode',12)->default('product'));
        Schema::table('product_variants',fn(Blueprint $t)=>$t->unsignedBigInteger('stock_revision')->default(0));
        Schema::table('stock_ledgers',function(Blueprint $t){
            $t->integer('variant_quantity_before')->nullable();
            $t->integer('variant_quantity_after')->nullable();
            $t->unsignedBigInteger('variant_stock_revision')->nullable();
        });
    }
    public function down(): void
    {
        // Never silently collapse independently allocated stock into legacy mode.
        if(\Illuminate\Support\Facades\DB::table('products')->where('stock_mode','variant')->exists())
            throw new \RuntimeException('Reconcile variant stock before rollback.');
        Schema::table('stock_ledgers',fn(Blueprint $t)=>$t->dropColumn(['variant_quantity_before','variant_quantity_after','variant_stock_revision']));
        Schema::table('product_variants',fn(Blueprint $t)=>$t->dropColumn('stock_revision'));
        Schema::table('products',fn(Blueprint $t)=>$t->dropColumn('stock_mode'));
    }
};
