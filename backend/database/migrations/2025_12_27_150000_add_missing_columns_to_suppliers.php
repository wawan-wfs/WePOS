<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Add missing columns to suppliers table
        if (Schema::hasTable('suppliers') && !Schema::hasColumn('suppliers', 'category')) {
            Schema::table('suppliers', function (Blueprint $table) {
                $table->string('category', 100)->nullable()->after('address');
            });
        }

        if (Schema::hasTable('suppliers') && !Schema::hasColumn('suppliers', 'total_orders')) {
            $hasStatus = Schema::hasColumn('suppliers', 'status');
            Schema::table('suppliers', function (Blueprint $table) use ($hasStatus) {
                $col = $table->integer('total_orders')->default(0);
                if ($hasStatus) {
                    $col->after('status');
                }
            });
        }

        if (Schema::hasTable('suppliers') && !Schema::hasColumn('suppliers', 'total_value')) {
            Schema::table('suppliers', function (Blueprint $table) {
                $table->decimal('total_value', 15, 2)->default(0)->after('total_orders');
            });
        }

        if (Schema::hasTable('suppliers') && !Schema::hasColumn('suppliers', 'last_order_date')) {
            Schema::table('suppliers', function (Blueprint $table) {
                $table->date('last_order_date')->nullable()->after('total_value');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('suppliers')) {
            Schema::table('suppliers', function (Blueprint $table) {
                if (Schema::hasColumn('suppliers', 'category')) {
                    $table->dropColumn('category');
                }
                if (Schema::hasColumn('suppliers', 'total_orders')) {
                    $table->dropColumn('total_orders');
                }
                if (Schema::hasColumn('suppliers', 'total_value')) {
                    $table->dropColumn('total_value');
                }
                if (Schema::hasColumn('suppliers', 'last_order_date')) {
                    $table->dropColumn('last_order_date');
                }
            });
        }
    }
};
