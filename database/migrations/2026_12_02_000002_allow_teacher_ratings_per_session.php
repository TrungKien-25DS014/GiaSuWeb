<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Keep an index for the enrollment foreign key before dropping the monthly key.
        if (! Schema::hasIndex('teacher_ratings', 'teacher_ratings_enrollment_id_index')) {
            Schema::table('teacher_ratings', function (Blueprint $table) {
                $table->index('enrollment_id');
            });
        }

        if (Schema::hasIndex('teacher_ratings', 'teacher_ratings_enrollment_id_month_key_unique')) {
            Schema::table('teacher_ratings', function (Blueprint $table) {
                $table->dropUnique(['enrollment_id', 'month_key']);
            });
        }
    }

    public function down(): void
    {
        if (DB::table('teacher_ratings')->groupBy('enrollment_id', 'month_key')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('The monthly unique key cannot be restored while multiple ratings exist in the same month.');
        }

        Schema::table('teacher_ratings', function (Blueprint $table) {
            $table->unique(['enrollment_id', 'month_key']);
        });
        Schema::table('teacher_ratings', function (Blueprint $table) {
            $table->dropIndex(['enrollment_id']);
        });
    }
};
