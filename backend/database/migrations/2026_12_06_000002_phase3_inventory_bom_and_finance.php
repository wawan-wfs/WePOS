<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ingredients')) {
            Schema::create('ingredients', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->string('name');
                $table->string('sku', 60)->nullable();
                $table->string('unit', 20)->default('gr');
                $table->decimal('stock_quantity', 12, 3)->default(0);
                $table->decimal('low_stock_threshold', 12, 3)->default(0);
                $table->decimal('cost_per_unit', 12, 4)->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();

                $table->index(['store_id', 'is_active']);
            });
        }

        if (! Schema::hasTable('ingredient_ledgers')) {
            Schema::create('ingredient_ledgers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->foreignId('ingredient_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('type', 32);
                $table->decimal('quantity', 12, 3);
                $table->decimal('quantity_before', 12, 3);
                $table->decimal('quantity_after', 12, 3);
                $table->decimal('unit_cost', 12, 4)->nullable();
                $table->string('reference_type', 60)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->string('notes', 500)->nullable();
                $table->timestamps();

                $table->index(['store_id', 'ingredient_id', 'created_at'], 'ing_ledgers_store_ing_created_idx');
            });
        }

        if (! Schema::hasTable('product_recipes')) {
            Schema::create('product_recipes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->foreignId('product_id')->constrained()->cascadeOnDelete();
                $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
                $table->foreignId('ingredient_id')->constrained()->cascadeOnDelete();
                $table->decimal('quantity', 12, 3);
                $table->timestamps();

                $table->index(['product_id', 'variant_id']);
            });
        }

        if (Schema::hasTable('order_items') && ! Schema::hasColumn('order_items', 'cost_price')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->decimal('cost_price', 12, 2)->default(0)->after('unit_price');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('order_items') && Schema::hasColumn('order_items', 'cost_price')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->dropColumn('cost_price');
            });
        }

        Schema::dropIfExists('product_recipes');
        Schema::dropIfExists('ingredient_ledgers');
        Schema::dropIfExists('ingredients');
    }
};
