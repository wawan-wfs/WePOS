<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('orders')) {
            if (! Schema::hasIndex('orders', 'orders_store_rev_created_idx')) {
                Schema::table('orders', function (Blueprint $table) {
                    $table->index(['store_id', 'payment_status', 'status', 'created_at'], 'orders_store_rev_created_idx');
                });
            }
            if (! Schema::hasIndex('orders', 'orders_store_shift_idx')) {
                Schema::table('orders', function (Blueprint $table) {
                    $table->index(['store_id', 'shift_id'], 'orders_store_shift_idx');
                });
            }
        }

        if (Schema::hasTable('order_items') && ! Schema::hasIndex('order_items', 'order_items_order_product_idx')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->index(['order_id', 'product_id'], 'order_items_order_product_idx');
            });
        }

        if (Schema::hasTable('stock_ledgers') && ! Schema::hasIndex('stock_ledgers', 'stock_ledgers_store_created_idx')) {
            Schema::table('stock_ledgers', function (Blueprint $table) {
                $table->index(['store_id', 'created_at'], 'stock_ledgers_store_created_idx');
            });
        }

        if (Schema::hasTable('shifts') && ! Schema::hasIndex('shifts', 'shifts_store_user_status_idx')) {
            Schema::table('shifts', function (Blueprint $table) {
                $table->index(['store_id', 'user_id', 'status'], 'shifts_store_user_status_idx');
            });
        }

        if (Schema::hasTable('payments') && ! Schema::hasIndex('payments', 'payments_order_method_idx')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->index(['order_id', 'payment_method'], 'payments_order_method_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders')) {
            if (Schema::hasIndex('orders', 'orders_store_rev_created_idx')) {
                Schema::table('orders', function (Blueprint $table) {
                    $table->dropIndex('orders_store_rev_created_idx');
                });
            }
            if (Schema::hasIndex('orders', 'orders_store_shift_idx')) {
                Schema::table('orders', function (Blueprint $table) {
                    $table->dropIndex('orders_store_shift_idx');
                });
            }
        }

        if (Schema::hasTable('order_items') && Schema::hasIndex('order_items', 'order_items_order_product_idx')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->dropIndex('order_items_order_product_idx');
            });
        }

        if (Schema::hasTable('stock_ledgers') && Schema::hasIndex('stock_ledgers', 'stock_ledgers_store_created_idx')) {
            Schema::table('stock_ledgers', function (Blueprint $table) {
                $table->dropIndex('stock_ledgers_store_created_idx');
            });
        }

        if (Schema::hasTable('shifts') && Schema::hasIndex('shifts', 'shifts_store_user_status_idx')) {
            Schema::table('shifts', function (Blueprint $table) {
                $table->dropIndex('shifts_store_user_status_idx');
            });
        }

        if (Schema::hasTable('payments') && Schema::hasIndex('payments', 'payments_order_method_idx')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropIndex('payments_order_method_idx');
            });
        }
    }
};
