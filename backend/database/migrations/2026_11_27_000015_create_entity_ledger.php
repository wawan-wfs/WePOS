<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
    public function up(): void{
        Schema::table('finance_authorizations',function(Blueprint $t){
            $t->text('opening_lines')->nullable();$t->date('due_date')->nullable();
        });
        Schema::create('entity_gl_entries',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('authorization_id')->unique();
            $t->unsignedBigInteger('actor_id');$t->string('kind',24);$t->unsignedBigInteger('source_id');
            $t->unsignedBigInteger('reverses_id')->nullable()->unique();
            $t->unsignedBigInteger('amount_minor');$t->text('lines');$t->string('digest',64);$t->timestamp('created_at');
            $t->unique(['store_id','kind','source_id'],'entity_source_unique');$t->index(['store_id','created_at']);
        });
    }
    public function down(): void{
        if(DB::table('entity_gl_entries')->exists()||DB::table('finance_authorizations')->whereNotNull('opening_lines')->orWhereNotNull('due_date')->exists()||
            DB::table('finance_authorizations')->whereIn('kind',['entity_opening','ap_bank_match','ar_bank_match','bank_match_reverse'])->exists())throw new \RuntimeException('Entity evidence retained.');
        Schema::dropIfExists('entity_gl_entries');Schema::table('finance_authorizations',fn(Blueprint $t)=>$t->dropColumn(['opening_lines','due_date']));
    }
};
