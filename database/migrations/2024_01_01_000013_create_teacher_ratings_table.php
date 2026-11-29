<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_ratings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('teacher_id');
            $table->uuid('enrollment_id');
            $table->unsignedTinyInteger('stars');          // 1-5
            $table->text('comment')->nullable();
            $table->string('month_key', 7);                // vd: 2026-09
            $table->timestamps();

            $table->foreign('teacher_id')->references('id')->on('teacher_profiles')->cascadeOnDelete();
            $table->foreign('enrollment_id')->references('id')->on('enrollments')->cascadeOnDelete();
            $table->unique(['enrollment_id', 'month_key']); // 1 học sinh chấm 1 lần / khóa / tháng (chấm lại = cập nhật)
            $table->index(['teacher_id', 'month_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_ratings');
    }
};
