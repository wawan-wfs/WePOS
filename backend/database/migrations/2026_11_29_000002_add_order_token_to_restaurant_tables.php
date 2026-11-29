<?php

use App\Models\Table;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurant_tables', function (Blueprint $table) {
            $table->string('order_token', 40)->nullable()->unique()->after('status');
        });

        // Every existing table gets its own link; old QR codes never existed, so no redirect concerns.
        Table::withoutGlobalScopes()->whereNull('order_token')->each(function (Table $table) {
            $table->forceFill(['order_token' => Str::random(40)])->save();
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_tables', function (Blueprint $table) {
            $table->dropUnique(['order_token']);
            $table->dropColumn('order_token');
        });
    }
};
