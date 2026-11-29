<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('course_id');
            $table->uuid('student_id');
            // pending_confirmation (học sinh đăng ký, chờ gia sư) -> active (gia sư xác nhận) -> completed
            //                                       \-> rejected (gia sư từ chối / quá hạn)  \-> abandoned (nghỉ ngang)
            // cancelled: trạng thái dự phòng (đơn bị huỷ)
            $table->enum('status', [
                'pending_confirmation', 'active',
                'rejected', 'cancelled', 'abandoned', 'completed',
            ])->default('pending_confirmation');
            $table->timestamp('material_access_expires_at')->nullable();
            $table->unsignedInteger('missed_session_count')->default(0);
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->foreign('course_id')->references('id')->on('courses')->cascadeOnDelete();
            $table->foreign('student_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index(['course_id', 'status']);
            $table->index(['student_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollments');
    }
};
