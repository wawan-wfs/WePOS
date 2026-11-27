<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
    public function up(): void{
        Schema::table('finance_authorizations',fn(Blueprint $t)=>$t->text('credit_allocations')->nullable());
        Schema::table('supplier_payable_entries',function(Blueprint $t){
            $t->dropUnique('supplier_payable_unique_event');
            $t->unique(['store_id','authorization_id','kind','invoice_authorization_id'],'supplier_payable_unique_event');
        });
    }
    public function down(): void{
        if(DB::table('finance_authorizations')->whereNotNull('credit_allocations')->exists())throw new \RuntimeException('Allocated credit evidence retained.');
        Schema::table('supplier_payable_entries',function(Blueprint $t){
            $t->dropUnique('supplier_payable_unique_event');
            $t->unique(['store_id','authorization_id','kind'],'supplier_payable_unique_event');
        });
        Schema::table('finance_authorizations',fn(Blueprint $t)=>$t->dropColumn('credit_allocations'));
    }
};
