<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('pos_web_request_keys', function (Blueprint $table) {
            // Keep the historical global namespace and default collation.
            $table->string('request_key', 100)->primary();
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('user_id');
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('order_id')->nullable()->unique();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_web_request_keys');
    }
};
