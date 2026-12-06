<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'pin_hash')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('pin_hash', 255)->nullable()->after('password');
            });
        }

        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'parent_order_id')) {
                $table->foreignId('parent_order_id')
                    ->nullable()
                    ->after('shift_id')
                    ->constrained('orders')
                    ->nullOnDelete();
            }

            if (!Schema::hasColumn('orders', 'table_id')) {
                $table->foreignId('table_id')
                    ->nullable()
                    ->after('table_number')
                    ->constrained('restaurant_tables')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'parent_order_id')) {
                $table->dropConstrainedForeignId('parent_order_id');
            }
            if (Schema::hasColumn('orders', 'table_id')) {
                $table->dropConstrainedForeignId('table_id');
            }
        });

        if (Schema::hasColumn('users', 'pin_hash')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('pin_hash');
            });
        }
    }
};
