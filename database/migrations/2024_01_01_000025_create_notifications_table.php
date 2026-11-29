<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id'); // 1 bảng dùng chung cho student/teacher/admin, lọc theo user_id đang đăng nhập
            $table->string('type', 64); // vd: teacher.profile_rejected, student.enrollment_confirmed, admin.new_teacher_pending...
            $table->string('title');
            $table->text('body')->nullable();
            $table->string('link_url')->nullable(); // điều hướng khi click, nullable
            $table->timestamp('read_at')->nullable(); // null = chưa đọc
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index(['user_id', 'read_at']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
