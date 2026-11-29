<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phần 4 / R3: lịch sử khóa tài khoản do ADMIN thực hiện (khóa có thời hạn hoặc vĩnh viễn, kèm lý do).
 * - suspended_until = NULL  => khóa vĩnh viễn (users.status = 'banned', chỉ admin mở lại thủ công, không bao giờ tự mở).
 * - suspended_until có giá trị => khóa có thời hạn (users.status = 'suspended'), job schedule:lift-suspensions tự mở khi hết hạn.
 * - lifted_at = NULL => đợt khóa đang hiệu lực. Khóa tự động theo rating vẫn nằm ở teacher_suspensions (không đổi).
 * An toàn khi chạy lại: bỏ qua nếu bảng đã tồn tại. Tương thích MySQL/MariaDB và SQLite (test).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_suspensions')) {
            return;
        }

        Schema::create('user_suspensions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('source', 20)->default('admin');
            $table->text('reason');
            $table->dateTime('suspended_from');
            $table->dateTime('suspended_until')->nullable();
            $table->uuid('suspended_by')->nullable();
            $table->dateTime('lifted_at')->nullable();
            $table->uuid('lifted_by')->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('suspended_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('lifted_by')->references('id')->on('users')->nullOnDelete();
            $table->index(['user_id', 'lifted_at']);
            $table->index(['lifted_at', 'suspended_until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_suspensions');
    }
};
