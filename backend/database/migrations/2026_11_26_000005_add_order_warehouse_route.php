<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders',function(Blueprint $t){
            $t->unsignedBigInteger('warehouse_id')->nullable();
            $t->index(['store_id','warehouse_id']);
        });
    }
    public function down(): void
    {
        if(DB::table('orders')->whereNotNull('warehouse_id')->exists())throw new \RuntimeException('Order warehouse evidence cannot be dropped.');
        Schema::table('orders',function(Blueprint $t){$t->dropIndex(['store_id','warehouse_id']);$t->dropColumn('warehouse_id');});
    }
};
