<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_suspensions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('teacher_id');
            $table->string('month_key', 7);
            $table->float('avg_rating');
            $table->dateTime('suspended_from');
            $table->dateTime('suspended_until');
            $table->timestamp('lifted_at')->nullable();
            $table->timestamps();

            $table->foreign('teacher_id')->references('id')->on('teacher_profiles')->cascadeOnDelete();
            $table->unique(['teacher_id', 'month_key']);   // 1 tháng chỉ bị khóa 1 lần dù scheduler chạy lại
            $table->index('suspended_until');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_suspensions');
    }
};
