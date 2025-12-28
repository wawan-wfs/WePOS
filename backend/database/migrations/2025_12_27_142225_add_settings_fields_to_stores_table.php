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
        Schema::table('stores', function (Blueprint $table) {
            if (!Schema::hasColumn('stores', 'tax_rate')) {
                $table->decimal('tax_rate', 5, 2)->default(0)->after('timezone');
            }
            if (!Schema::hasColumn('stores', 'service_charge')) {
                $table->decimal('service_charge', 5, 2)->default(0)->after('tax_rate');
            }
            if (!Schema::hasColumn('stores', 'receipt_header')) {
                $table->text('receipt_header')->nullable()->after('service_charge');
            }
            if (!Schema::hasColumn('stores', 'receipt_footer')) {
                $table->text('receipt_footer')->nullable()->after('receipt_header');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn(['tax_rate', 'service_charge', 'receipt_header', 'receipt_footer']);
        });
    }
};
