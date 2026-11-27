<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration{
    public function up(): void{
        Schema::table('finance_authorizations',fn(Blueprint $t)=>$t->text('credit_noncash_tenders')->nullable());
        Schema::table('pos_credit_accounts',fn(Blueprint $t)=>$t->unsignedBigInteger('noncash_minor')->default(0));
        Schema::create('pos_credit_tender_references',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('authorization_id');
            $t->string('method',16);$t->string('reference',80);$t->string('document_sha256',64);$t->unsignedBigInteger('amount_minor');
            $t->unique(['store_id','method','reference']);$t->unique(['authorization_id','method']);
        });
    }
    public function down(): void{
        if(DB::table('pos_credit_tender_references')->exists()||DB::table('finance_authorizations')->whereNotNull('credit_noncash_tenders')->exists())
            throw new \RuntimeException('Retain credit tender evidence.');
        Schema::dropIfExists('pos_credit_tender_references');
        Schema::table('pos_credit_accounts',fn(Blueprint $t)=>$t->dropColumn('noncash_minor'));
        Schema::table('finance_authorizations',fn(Blueprint $t)=>$t->dropColumn('credit_noncash_tenders'));
    }
};
