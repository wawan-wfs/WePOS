<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration{
    public function up(): void{
        Schema::create('actual_cost_snapshots',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('order_id');
            $t->unsignedBigInteger('product_id');$t->unsignedBigInteger('variant_key');
            $t->unsignedBigInteger('stock_ledger_id')->unique();$t->unsignedBigInteger('sale_ledger_id');
            $t->string('kind',12);$t->string('method',24);$t->unsignedInteger('quantity');
            $t->unsignedBigInteger('cost_minor');$t->string('history_digest',64);$t->text('allocations');
            $t->timestamp('created_at');$t->unique(['sale_ledger_id','kind']);
            $t->index(['store_id','product_id','variant_key','kind'],'actual_cost_scope');
            $t->index(['store_id','created_at']);
        });
    }
    public function down(): void{
        if(DB::table('actual_cost_snapshots')->exists())throw new \RuntimeException('Cost evidence retained.');
        Schema::dropIfExists('actual_cost_snapshots');
    }
};
