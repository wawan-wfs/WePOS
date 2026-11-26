<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mobile_checkout_receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('user_id');
            $table->uuid('request_key');
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('order_id')->nullable();
            $table->text('receipt')->nullable();
            $table->timestamp('created_at');
            $table->unique(['store_id', 'user_id', 'request_key'], 'mobile_checkout_scope_key');
            $table->unique('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_checkout_receipts');
    }
};
