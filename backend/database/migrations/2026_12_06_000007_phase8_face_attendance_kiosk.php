<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'face_descriptor')) {
                $table->json('face_descriptor')->nullable()->after('pin_hash');
            }
            if (!Schema::hasColumn('users', 'face_photo')) {
                $table->string('face_photo', 255)->nullable()->after('face_descriptor');
            }
        });

        Schema::table('staff_attendances', function (Blueprint $table) {
            if (!Schema::hasColumn('staff_attendances', 'photo_path')) {
                $table->string('photo_path', 255)->nullable()->after('notes');
            }
            if (!Schema::hasColumn('staff_attendances', 'match_score')) {
                $table->decimal('match_score', 5, 4)->nullable()->after('photo_path');
            }
        });
    }

    public function down(): void
    {
        Schema::table('staff_attendances', function (Blueprint $table) {
            foreach (['match_score', 'photo_path'] as $col) {
                if (Schema::hasColumn('staff_attendances', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('users', function (Blueprint $table) {
            foreach (['face_photo', 'face_descriptor'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
