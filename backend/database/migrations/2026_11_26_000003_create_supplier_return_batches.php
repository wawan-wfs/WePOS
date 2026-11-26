<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('supplier_return_batches',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('purchase_order_id');
            $t->unsignedBigInteger('receipt_batch_id');$t->unsignedBigInteger('supplier_id');
            $t->unsignedBigInteger('requested_by');$t->unsignedBigInteger('approved_by')->nullable();
            $t->string('state',20);$t->string('reason',255);$t->text('plan');
            $t->text('evidence')->nullable();$t->timestamp('created_at');$t->timestamp('approved_at')->nullable();
            $t->index(['store_id','receipt_batch_id','state']);
            $t->index(['store_id','purchase_order_id','id']);
        });
    }
    public function down(): void
    {
        if(DB::table('supplier_return_batches')->exists())throw new \RuntimeException('Supplier return evidence cannot be dropped.');
        Schema::dropIfExists('supplier_return_batches');
    }
};
