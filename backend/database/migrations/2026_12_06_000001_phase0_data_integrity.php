<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('users') && !Schema::hasColumn('users', 'deleted_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->softDeletes();
            });
        }

        if (Schema::hasTable('suppliers') && !Schema::hasColumn('suppliers', 'deleted_at')) {
            Schema::table('suppliers', function (Blueprint $table) {
                $table->softDeletes();
            });
        }

        if (Schema::hasTable('order_item_modifiers')) {
            Schema::table('order_item_modifiers', function (Blueprint $table) {
                $table->dropForeign(['modifier_option_id']);
            });

            Schema::table('order_item_modifiers', function (Blueprint $table) {
                $table->unsignedBigInteger('modifier_option_id')->nullable()->change();
                $table->foreign('modifier_option_id')
                    ->references('id')
                    ->on('modifier_options')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('discounts')) {
            if (Schema::hasIndex('discounts', 'discounts_code_unique')) {
                Schema::table('discounts', function (Blueprint $table) {
                    $table->dropUnique('discounts_code_unique');
                });
            }
            if (!Schema::hasIndex('discounts', 'discounts_store_code_unique')) {
                Schema::table('discounts', function (Blueprint $table) {
                    $table->unique(['store_id', 'code'], 'discounts_store_code_unique');
                });
            }
        }

        if (Schema::hasTable('purchase_orders')) {
            if (Schema::hasIndex('purchase_orders', 'purchase_orders_po_number_unique')) {
                Schema::table('purchase_orders', function (Blueprint $table) {
                    $table->dropUnique('purchase_orders_po_number_unique');
                });
            }
            if (!Schema::hasIndex('purchase_orders', 'purchase_orders_store_po_number_unique')) {
                Schema::table('purchase_orders', function (Blueprint $table) {
                    $table->unique(['store_id', 'po_number'], 'purchase_orders_store_po_number_unique');
                });
            }
        }

        if (Schema::hasTable('orders')) {
            if (Schema::hasIndex('orders', 'orders_idempotency_key_unique')) {
                Schema::table('orders', function (Blueprint $table) {
                    $table->dropUnique('orders_idempotency_key_unique');
                });
            }
            if (!Schema::hasIndex('orders', 'orders_store_idempotency_key_unique')) {
                Schema::table('orders', function (Blueprint $table) {
                    $table->unique(['store_id', 'idempotency_key'], 'orders_store_idempotency_key_unique');
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders')) {
            if (Schema::hasIndex('orders', 'orders_store_idempotency_key_unique')) {
                Schema::table('orders', function (Blueprint $table) {
                    $table->dropUnique('orders_store_idempotency_key_unique');
                });
            }
            if (!Schema::hasIndex('orders', 'orders_idempotency_key_unique')) {
                Schema::table('orders', function (Blueprint $table) {
                    $table->unique('idempotency_key', 'orders_idempotency_key_unique');
                });
            }
        }

        if (Schema::hasTable('purchase_orders')) {
            if (Schema::hasIndex('purchase_orders', 'purchase_orders_store_po_number_unique')) {
                Schema::table('purchase_orders', function (Blueprint $table) {
                    $table->dropUnique('purchase_orders_store_po_number_unique');
                });
            }
            if (!Schema::hasIndex('purchase_orders', 'purchase_orders_po_number_unique')) {
                Schema::table('purchase_orders', function (Blueprint $table) {
                    $table->unique('po_number', 'purchase_orders_po_number_unique');
                });
            }
        }

        if (Schema::hasTable('discounts')) {
            if (Schema::hasIndex('discounts', 'discounts_store_code_unique')) {
                Schema::table('discounts', function (Blueprint $table) {
                    $table->dropUnique('discounts_store_code_unique');
                });
            }
            if (!Schema::hasIndex('discounts', 'discounts_code_unique')) {
                Schema::table('discounts', function (Blueprint $table) {
                    $table->unique('code', 'discounts_code_unique');
                });
            }
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'deleted_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }
    }
};
