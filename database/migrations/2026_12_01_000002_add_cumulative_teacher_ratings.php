<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teacher_profiles', function (Blueprint $table) {
            $table->unsignedBigInteger('rating_total')->default(0)->after('rating_avg_month');
        });

        Schema::table('teacher_ratings', function (Blueprint $table) {
            $table->uuid('course_session_id')->nullable()->after('enrollment_id');
        });

        // Existing ratings are still real ratings, so preserve them as the cumulative starting total.
        $totals = DB::table('teacher_ratings')
            ->selectRaw('teacher_id, sum(stars) as total')
            ->groupBy('teacher_id')
            ->get();

        foreach ($totals as $row) {
            DB::table('teacher_profiles')
                ->where('id', $row->teacher_id)
                ->update(['rating_total' => (int) $row->total]);
        }

        Schema::table('teacher_ratings', function (Blueprint $table) {
            $table->foreign('course_session_id')->references('id')->on('course_sessions')->cascadeOnDelete();
            $table->unique(['enrollment_id', 'course_session_id'], 'teacher_ratings_enrollment_session_unique');
        });
    }

    public function down(): void
    {
        Schema::table('teacher_ratings', function (Blueprint $table) {
            $table->dropForeign(['course_session_id']);
            $table->dropUnique('teacher_ratings_enrollment_session_unique');
            $table->dropColumn('course_session_id');
        });

        Schema::table('teacher_profiles', function (Blueprint $table) {
            $table->dropColumn('rating_total');
        });
    }
};
