<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discounts', function (Blueprint $table) {
            if (!Schema::hasColumn('discounts', 'rule_type')) {
                $table->string('rule_type', 24)->default('voucher')->after('type');
            }
            if (!Schema::hasColumn('discounts', 'auto_apply')) {
                $table->boolean('auto_apply')->default(false)->after('rule_type');
            }
            if (!Schema::hasColumn('discounts', 'schedule_days')) {
                $table->json('schedule_days')->nullable()->after('end_date');
            }
            if (!Schema::hasColumn('discounts', 'start_time')) {
                $table->string('start_time', 5)->nullable()->after('schedule_days');
            }
            if (!Schema::hasColumn('discounts', 'end_time')) {
                $table->string('end_time', 5)->nullable()->after('start_time');
            }
            if (!Schema::hasColumn('discounts', 'buy_qty')) {
                $table->unsignedInteger('buy_qty')->nullable()->after('end_time');
            }
            if (!Schema::hasColumn('discounts', 'get_qty')) {
                $table->unsignedInteger('get_qty')->nullable()->after('buy_qty');
            }
            if (!Schema::hasColumn('discounts', 'target_product_ids')) {
                $table->json('target_product_ids')->nullable()->after('get_qty');
            }
            if (!Schema::hasColumn('discounts', 'target_category_ids')) {
                $table->json('target_category_ids')->nullable()->after('target_product_ids');
            }
        });

        if (!Schema::hasColumn('products', 'kitchen_station')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('kitchen_station', 24)->default('kitchen')->after('has_modifiers');
            });
        }

        if (!Schema::hasColumn('order_items', 'kitchen_station')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->string('kitchen_station', 24)->default('kitchen')->after('kitchen_status');
            });
        }

        if (!Schema::hasTable('payment_transactions')) {
            Schema::create('payment_transactions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->foreignId('order_id')->constrained()->cascadeOnDelete();
                $table->string('provider', 32);
                $table->string('external_id', 120)->unique();
                $table->text('qr_string')->nullable();
                $table->decimal('amount', 12, 2);
                $table->string('status', 24)->default('pending');
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->json('raw_payload')->nullable();
                $table->timestamps();

                $table->index(['store_id', 'order_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');

        if (Schema::hasColumn('order_items', 'kitchen_station')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->dropColumn('kitchen_station');
            });
        }

        if (Schema::hasColumn('products', 'kitchen_station')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('kitchen_station');
            });
        }

        Schema::table('discounts', function (Blueprint $table) {
            foreach ([
                'target_category_ids',
                'target_product_ids',
                'get_qty',
                'buy_qty',
                'end_time',
                'start_time',
                'schedule_days',
                'auto_apply',
                'rule_type',
            ] as $col) {
                if (Schema::hasColumn('discounts', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
