<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'sales_channel')) {
                $table->string('sales_channel', 32)->nullable()->after('order_type');
            }
            if (!Schema::hasColumn('orders', 'channel_commission')) {
                $table->decimal('channel_commission', 12, 2)->default(0)->after('service_charge');
            }
        });

        if (!Schema::hasColumn('users', 'commission_rate')) {
            Schema::table('users', function (Blueprint $table) {
                $table->decimal('commission_rate', 5, 2)->default(0)->after('pin_hash');
            });
        }

        if (!Schema::hasTable('product_channel_prices')) {
            Schema::create('product_channel_prices', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->foreignId('product_id')->constrained()->cascadeOnDelete();
                $table->string('channel', 32);
                $table->decimal('price', 12, 2);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['product_id', 'channel']);
                $table->index(['store_id', 'channel']);
            });
        }

        if (!Schema::hasTable('store_user')) {
            Schema::create('store_user', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->string('role_name', 50)->nullable();
                $table->boolean('is_default')->default(false);
                $table->timestamps();

                $table->unique(['user_id', 'store_id']);
            });
        }

        if (!Schema::hasTable('stock_transfers')) {
            Schema::create('stock_transfers', function (Blueprint $table) {
                $table->id();
                $table->string('transfer_number', 50)->unique();
                $table->foreignId('from_store_id')->constrained('stores')->cascadeOnDelete();
                $table->foreignId('to_store_id')->constrained('stores')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users');
                $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('status', 24)->default('in_transit');
                $table->text('notes')->nullable();
                $table->timestamp('received_at')->nullable();
                $table->timestamps();

                $table->index(['from_store_id', 'status']);
                $table->index(['to_store_id', 'status']);
            });
        }

        if (!Schema::hasTable('stock_transfer_items')) {
            Schema::create('stock_transfer_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('stock_transfer_id')->constrained('stock_transfers')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products');
                $table->foreignId('target_product_id')->nullable()->constrained('products')->nullOnDelete();
                $table->string('product_name', 255);
                $table->string('sku', 100)->nullable();
                $table->unsignedInteger('quantity');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('staff_attendances')) {
            Schema::create('staff_attendances', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->timestamp('clock_in_at');
                $table->timestamp('clock_out_at')->nullable();
                $table->string('method', 20)->default('pin');
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index(['store_id', 'user_id', 'clock_in_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_attendances');
        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('store_user');
        Schema::dropIfExists('product_channel_prices');

        if (Schema::hasColumn('users', 'commission_rate')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('commission_rate');
            });
        }

        Schema::table('orders', function (Blueprint $table) {
            foreach (['channel_commission', 'sales_channel'] as $col) {
                if (Schema::hasColumn('orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
