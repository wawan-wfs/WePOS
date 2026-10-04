<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reconcile historical schema drift.
 *
 * Several tables (suppliers, purchase_orders, purchase_order_items) were created by the
 * 2024 inventory migration with one shape, then "re-created" by 2025 migrations that were
 * skipped via hasTable(). Application code (models/controllers/React pages) was written
 * against the 2025 shape, so some columns were missing on a fresh install.
 *
 * Every step is guarded so the migration is safe on databases created either way.
 */
return new class extends Migration {
    public function up(): void
    {
        // ---- order_items.kitchen_status (used by Kitchen Display "item done") ----
        if (Schema::hasTable('order_items') && !Schema::hasColumn('order_items', 'kitchen_status')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->string('kitchen_status', 20)->default('pending')->after('notes'); // pending|preparing|done
            });
        }

        // ---- orders: cancel metadata + served timestamp ----
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (!Schema::hasColumn('orders', 'cancelled_at')) {
                    $table->timestamp('cancelled_at')->nullable();
                }
                if (!Schema::hasColumn('orders', 'cancel_reason')) {
                    $table->string('cancel_reason', 255)->nullable();
                }
                if (!Schema::hasColumn('orders', 'completed_at')) {
                    $table->timestamp('completed_at')->nullable();
                }
            });
        }

        // ---- payments.tendered_amount (cash handed over; `amount` = applied to the bill) ----
        if (Schema::hasTable('payments') && !Schema::hasColumn('payments', 'tendered_amount')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->decimal('tendered_amount', 15, 2)->nullable()->after('amount');
            });
        }

        // ---- suppliers.status (UI + controller use status; 2024 table only had is_active) ----
        if (Schema::hasTable('suppliers')) {
            $hadStatus = Schema::hasColumn('suppliers', 'status');
            if (!$hadStatus) {
                Schema::table('suppliers', function (Blueprint $table) {
                    $table->string('status', 20)->default('active')->after('notes');
                });
                if (Schema::hasColumn('suppliers', 'is_active')) {
                    DB::table('suppliers')->where('is_active', false)->update(['status' => 'inactive']);
                }
            }
            // Contact person / phone were nullable in 2024 but required by the app; keep nullable (data safety).
        }

        // ---- purchase_orders: status vocabulary + received_date ----
        if (Schema::hasTable('purchase_orders')) {
            if (!Schema::hasColumn('purchase_orders', 'received_date')) {
                Schema::table('purchase_orders', function (Blueprint $table) {
                    $table->date('received_date')->nullable()->after('expected_date');
                });
            }

            // 2024 shape: enum(draft, ordered, partial, received, cancelled) default draft.
            // App vocabulary: pending, ordered, partial, received, cancelled.
            Schema::table('purchase_orders', function (Blueprint $table) {
                $table->string('status', 20)->default('pending')->change();
            });
            DB::table('purchase_orders')->where('status', 'draft')->update(['status' => 'pending']);
        }

        // ---- purchase_order_items: unit_price (2024 shape used unit_cost NOT NULL) ----
        if (Schema::hasTable('purchase_order_items')) {
            if (!Schema::hasColumn('purchase_order_items', 'unit_price')) {
                Schema::table('purchase_order_items', function (Blueprint $table) {
                    $table->decimal('unit_price', 15, 2)->default(0)->after('quantity');
                });
                if (Schema::hasColumn('purchase_order_items', 'unit_cost')) {
                    DB::table('purchase_order_items')->update(['unit_price' => DB::raw('unit_cost')]);
                }
            }
            if (Schema::hasColumn('purchase_order_items', 'unit_cost')) {
                Schema::table('purchase_order_items', function (Blueprint $table) {
                    $table->decimal('unit_cost', 15, 2)->default(0)->change();
                });
            }
        }

        // ---- customers.birthday (collected by the customer form) ----
        if (Schema::hasTable('customers') && !Schema::hasColumn('customers', 'birthday')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->date('birthday')->nullable()->after('email');
            });
        }

        // ---- activity_logs (replaces the hard-coded sample feed) ----
        if (!Schema::hasTable('activity_logs')) {
            Schema::create('activity_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->nullable()->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('type', 40);           // order, product, stock, shift, employee, customer, ...
                $table->string('action', 40);         // created, updated, deleted, paid, cancelled, ...
                $table->string('description');
                $table->string('subject_type', 80)->nullable();
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->string('subject_name')->nullable();
                $table->json('properties')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamps();

                $table->index(['store_id', 'created_at']);
                $table->index(['store_id', 'type']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');

        if (Schema::hasColumn('customers', 'birthday')) {
            Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('birthday'));
        }
        if (Schema::hasColumn('payments', 'tendered_amount')) {
            Schema::table('payments', fn (Blueprint $t) => $t->dropColumn('tendered_amount'));
        }
        if (Schema::hasColumn('order_items', 'kitchen_status')) {
            Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn('kitchen_status'));
        }
        Schema::table('orders', function (Blueprint $table) {
            foreach (['cancelled_at', 'cancel_reason', 'completed_at'] as $col) {
                if (Schema::hasColumn('orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
        // Status/unit_price/received_date reconciliation is intentionally not reverted (data-preserving).
    }
};
