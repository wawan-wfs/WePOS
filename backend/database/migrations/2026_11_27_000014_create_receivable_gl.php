<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
    public function up(): void{
        Schema::create('receivable_gl_entries',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('authorization_id');$t->unsignedBigInteger('opening_authorization_id');
            $t->unsignedBigInteger('actor_id');$t->unsignedBigInteger('reverses_id')->nullable()->unique();
            $t->string('kind',24);$t->unsignedBigInteger('amount_minor');$t->text('lines');
            $t->string('digest',64);$t->string('reason',255);$t->timestamp('created_at');
            $t->unique(['authorization_id','kind']);$t->index(['store_id','opening_authorization_id','id'],'receivable_opening_scope');
            $t->index(['store_id','created_at']);
        });
    }
    public function down(): void{
        if(DB::table('receivable_gl_entries')->exists()||DB::table('finance_authorizations')->whereIn('kind',['receivable_opening','receivable_collection'])->exists())
            throw new \RuntimeException('Receivable evidence retained.');
        Schema::dropIfExists('receivable_gl_entries');
    }
};
