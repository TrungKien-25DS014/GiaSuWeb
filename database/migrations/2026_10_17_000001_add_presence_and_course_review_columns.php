<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CHỈ THÊM cột/chỉ mục, không xóa bảng/cột/dữ liệu nào (không đụng tới nghiệp vụ thanh toán đã gỡ ở migration 000030).
 *  - users.last_seen_at: theo dõi "đang online" (heartbeat + hết hạn sau N phút, xem config giasu.presence_minutes).
 *  - courses.approval_status + cột ghi nhận duyệt: quy trình Admin duyệt khóa học, KHÔNG sửa enum courses.status
 *    (an toàn cho cả MySQL và SQLite). Khóa đã published/closed từ trước được đánh dấu 'approved'.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'last_seen_at')) {
            Schema::table('users', function (Blueprint $t) {
                $t->timestamp('last_seen_at')->nullable();
                $t->index('last_seen_at');
            });
        }

        if (! Schema::hasColumn('courses', 'approval_status')) {
            Schema::table('courses', function (Blueprint $t) {
                // none = chưa gửi duyệt | pending = chờ Admin | approved | rejected
                $t->string('approval_status', 20)->default('none');
                $t->timestamp('submitted_at')->nullable();
                $t->uuid('reviewed_by')->nullable();
                $t->timestamp('reviewed_at')->nullable();
                $t->text('rejection_reason')->nullable();

                $t->index('approval_status');
                $t->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
            });

            // Khóa học đã công khai/đóng từ trước coi như đã được duyệt (không làm ẩn khóa đang chạy).
            DB::table('courses')->whereIn('status', ['published', 'closed'])->update(['approval_status' => 'approved']);
        }
    }

    /** Chỉ gỡ đúng các cột do migration này thêm. */
    public function down(): void
    {
        if (Schema::hasColumn('courses', 'approval_status')) {
            Schema::table('courses', function (Blueprint $t) {
                $t->dropForeign(['reviewed_by']);
                $t->dropIndex(['approval_status']);
                $t->dropColumn(['approval_status', 'submitted_at', 'reviewed_by', 'reviewed_at', 'rejection_reason']);
            });
        }
        if (Schema::hasColumn('users', 'last_seen_at')) {
            Schema::table('users', function (Blueprint $t) {
                $t->dropIndex(['last_seen_at']);
                $t->dropColumn('last_seen_at');
            });
        }
    }
};
