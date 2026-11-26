<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void{
        Schema::create('supplier_payable_entries',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('supplier_id');$t->unsignedBigInteger('receipt_batch_id');
            $t->unsignedBigInteger('authorization_id');$t->unsignedBigInteger('invoice_authorization_id');
            $t->unsignedBigInteger('actor_id');$t->unsignedBigInteger('reverses_id')->nullable()->unique();
            $t->string('kind',24);$t->unsignedBigInteger('amount_minor');$t->text('lines');$t->string('digest',64);
            $t->string('reason',255);$t->timestamp('created_at');
            $t->unique(['store_id','authorization_id','kind'],'supplier_payable_unique_event');
            $t->index(['store_id','invoice_authorization_id','id'],'supplier_payable_invoice');
            $t->index(['store_id','created_at']);
        });
    }
    public function down(): void{
        if(DB::table('supplier_payable_entries')->exists())throw new \RuntimeException('Payable journal retained.');
        Schema::dropIfExists('supplier_payable_entries');
    }
};
