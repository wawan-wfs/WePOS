<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration{
    public function up(): void
    {
        Schema::create('variant_opening_allocations',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('product_id')->unique();
            $t->unsignedBigInteger('user_id');$t->unsignedBigInteger('source_ledger_id');
            $t->integer('aggregate');$t->text('allocation');$t->char('source_hash',64);$t->timestamp('created_at');
        });
    }
    public function down(): void
    {
        if(DB::table('variant_opening_allocations')->exists())throw new \RuntimeException('Opening allocation evidence cannot be dropped.');
        Schema::dropIfExists('variant_opening_allocations');
    }
};
