<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * config/session.php mặc định SESSION_DRIVER=database nhưng dự án chưa có migration tạo bảng `sessions`
 * (website đăng nhập bằng session -> thiếu bảng này thì đăng nhập lỗi "Table 'sessions' doesn't exist").
 * Migration này CHỈ tạo bảng khi chưa tồn tại (an toàn nếu bạn đã tạo tay hoặc đang dùng SESSION_DRIVER=file).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sessions')) {
            return;
        }

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            // users.id là UUID trong dự án này -> không dùng foreignId() (bigint).
            $table->uuid('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        // Cố ý không drop: bảng có thể đã tồn tại từ trước migration này và đang chứa phiên đăng nhập.
    }
};
