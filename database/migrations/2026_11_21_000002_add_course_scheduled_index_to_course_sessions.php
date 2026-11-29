<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Thời khóa biểu học sinh lọc buổi theo (course_id IN ...) + khoảng scheduled_at. An toàn khi chạy lại; chạy được trên MySQL và SQLite.
return new class extends Migration
{
    private const INDEX = 'course_sessions_course_id_scheduled_at_index';

    public function up(): void
    {
        if (! Schema::hasTable('course_sessions') || Schema::hasIndex('course_sessions', self::INDEX)) {
            return;
        }

        Schema::table('course_sessions', function (Blueprint $table) {
            $table->index(['course_id', 'scheduled_at'], self::INDEX);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('course_sessions') && Schema::hasIndex('course_sessions', self::INDEX)) {
            Schema::table('course_sessions', function (Blueprint $table) {
                $table->dropIndex(self::INDEX);
            });
        }
    }
};
