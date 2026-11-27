<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration{
    public function up(): void{
        Schema::table('finance_authorizations',function(Blueprint $t){
            $t->text('warehouse_mapping')->nullable();$t->text('warehouse_physical')->nullable();$t->unsignedBigInteger('warehouse_default_id')->nullable();
        });
        Schema::create('warehouse_historical_sale_evidence',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('product_id')->unique();
            $t->unsignedBigInteger('authorization_id')->unique();$t->unsignedBigInteger('opening_id')->unique();
            $t->unsignedBigInteger('last_ledger_id');$t->string('digest',64);$t->timestamp('created_at');
        });
    }
    public function down(): void{
        if(DB::table('warehouse_historical_sale_evidence')->exists()||DB::table('finance_authorizations')->whereNotNull('warehouse_mapping')->exists())
            throw new \RuntimeException('Historical location evidence retained.');
        Schema::dropIfExists('warehouse_historical_sale_evidence');
        Schema::table('finance_authorizations',fn(Blueprint $t)=>$t->dropColumn(['warehouse_mapping','warehouse_physical','warehouse_default_id']));
    }
};
