<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('accounting_entries',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('order_id');
            $t->unsignedBigInteger('actor_id');$t->string('kind',20);$t->string('currency',3);
            $t->unsignedBigInteger('reverses_id')->nullable()->unique();$t->string('policy',32);
            $t->string('digest',64);$t->timestamp('created_at');
            $t->unique(['store_id','order_id','kind']);$t->index(['store_id','created_at','id']);
        });
        Schema::create('accounting_lines',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('entry_id');$t->string('account',40);
            $t->unsignedBigInteger('debit');$t->unsignedBigInteger('credit');
            $t->unique(['entry_id','account']);
        });
        Schema::create('finance_authorizations',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->string('kind',24);
            $t->unsignedBigInteger('subject_id');$t->unsignedBigInteger('variant_key')->default(0);
            $t->unsignedBigInteger('supplier_id')->nullable();$t->string('document_ref',80);
            $t->string('document_sha256',64);$t->unsignedBigInteger('amount_minor');
            $t->unsignedBigInteger('requested_by');$t->unsignedBigInteger('decided_by')->nullable();
            $t->string('state',20);$t->string('reason',255);$t->string('decision_reason',255)->nullable();
            $t->uuid('request_key');$t->string('request_hash',64);$t->timestamp('created_at');$t->timestamp('decided_at')->nullable();
            $t->unique(['store_id','requested_by','request_key']);$t->index(['store_id','kind','subject_id','variant_key','state'],'finance_subject_state');
            $t->index(['store_id','supplier_id','document_ref'],'finance_document_lookup');
        });
        Schema::create('standard_cost_snapshots',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('order_id');$t->unsignedBigInteger('sale_ledger_id');
            $t->unsignedBigInteger('stock_ledger_id')->unique();$t->unsignedBigInteger('authorization_id');
            $t->unsignedBigInteger('product_id');$t->unsignedBigInteger('variant_key');$t->string('kind',12);
            $t->unsignedInteger('quantity');$t->unsignedBigInteger('unit_minor');$t->unsignedBigInteger('value_minor');
            $t->timestamp('created_at');$t->unique(['sale_ledger_id','kind']);$t->index(['store_id','created_at']);
        });
    }
    public function down(): void
    {
        foreach(['standard_cost_snapshots','finance_authorizations','accounting_lines','accounting_entries'] as $t)
            if(DB::table($t)->exists())throw new \RuntimeException('Finance evidence cannot be dropped.');
        foreach(['standard_cost_snapshots','finance_authorizations','accounting_lines','accounting_entries'] as $t)Schema::dropIfExists($t);
    }
};
