<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration{
    public function up(): void{
        Schema::create('warehouse_opening_evidence',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('product_id')->unique();
            $t->unsignedBigInteger('user_id');$t->unsignedBigInteger('default_warehouse_id');
            $t->unsignedInteger('stock');$t->string('history_digest',64);$t->unsignedBigInteger('last_ledger_id');
            $t->text('allocation');$t->string('reason',255);$t->timestamp('created_at');
        });
    }
    public function down(): void{
        if(DB::table('warehouse_opening_evidence')->exists())throw new \RuntimeException('Opening allocation evidence retained.');
        Schema::dropIfExists('warehouse_opening_evidence');
    }
};
