<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Form "Gửi yêu cầu vinh danh" (trang Thành tích) cho phép tải ảnh minh chứng.
 * Chỉ THÊM 1 cột nullable — không đụng dữ liệu cũ. Ảnh lưu ở disk riêng tư (storage/app/private),
 * chỉ Admin xem được khi xét duyệt (xem AchievementApprovalController@evidenceImage).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_achievements', function (Blueprint $table) {
            $table->string('evidence_image_path', 255)->nullable()->after('evidence_url');
        });
    }

    public function down(): void
    {
        Schema::table('student_achievements', function (Blueprint $table) {
            $table->dropColumn('evidence_image_path');
        });
    }
};
