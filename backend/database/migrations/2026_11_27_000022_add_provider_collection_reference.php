<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration{
    public function up(): void{Schema::table('finance_authorizations',fn(Blueprint $t)=>$t->string('provider_order_ref',80)->nullable());}
    public function down(): void{
        if(DB::table('finance_authorizations')->whereNotNull('provider_order_ref')->exists())throw new \RuntimeException('Provider reference retained.');
        Schema::table('finance_authorizations',fn(Blueprint $t)=>$t->dropColumn('provider_order_ref'));
    }
};
