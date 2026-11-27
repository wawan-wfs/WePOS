<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration{
    public function up(): void
    {
        Schema::create('purchase_receipt_batches',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('store_id');$t->unsignedBigInteger('purchase_order_id');
            $t->unsignedBigInteger('user_id');$t->text('evidence');$t->timestamp('created_at');
            $t->index(['store_id','purchase_order_id']);
        });
    }
    public function down(): void
    {
        if(DB::table('purchase_receipt_batches')->exists())throw new \RuntimeException('Receipt evidence cannot be dropped.');
        Schema::dropIfExists('purchase_receipt_batches');
    }
};
