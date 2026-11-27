<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
    public function up(): void{Schema::table('finance_authorizations',function(Blueprint $t){
        $t->unsignedBigInteger('tax_minor')->nullable();$t->unsignedBigInteger('freight_minor')->nullable();
    });}
    public function down(): void{
        if(DB::table('finance_authorizations')->where('kind','supplier_invoice_partial')->exists())throw new \RuntimeException('Partial invoice evidence retained.');
        Schema::table('finance_authorizations',fn(Blueprint $t)=>$t->dropColumn(['tax_minor','freight_minor']));
    }
};
