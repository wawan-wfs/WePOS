<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
    public function up(): void{
        Schema::table('finance_authorizations',fn(Blueprint $t)=>$t->text('invoice_lines')->nullable());
    }
    public function down(): void{
        if(DB::table('finance_authorizations')->whereNotNull('invoice_lines')->orWhere('kind','supplier_payment')->exists())
            throw new \RuntimeException('Finance document evidence retained.');
        Schema::table('finance_authorizations',fn(Blueprint $t)=>$t->dropColumn('invoice_lines'));
    }
};
