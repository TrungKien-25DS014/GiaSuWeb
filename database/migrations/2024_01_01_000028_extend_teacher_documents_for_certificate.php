<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->setDocumentTypes(['id_card', 'degree', 'certificate', 'other']);

        Schema::table('teacher_documents', function (Blueprint $table) {
            // Kết quả gợi ý thô từ Gemini (vd {"topic":"TOEIC","score":"800"}) - chỉ Admin xem, không public.
            $table->text('ocr_text')->nullable()->after('size');
            // Dòng tóm tắt do Admin xác nhận/sửa lại, hiển thị công khai trên hồ sơ gia sư sau khi duyệt.
            $table->string('display_text')->nullable()->after('ocr_text');
            $table->boolean('is_public')->default(false)->after('display_text');
            // Riêng cho certificate: pending/approved/rejected (id_card/degree vẫn duyệt gộp theo hồ sơ như cũ).
            $table->enum('review_status', ['pending', 'approved', 'rejected'])->default('pending')->after('is_public');
        });
    }

    public function down(): void
    {
        Schema::table('teacher_documents', function (Blueprint $table) {
            $table->dropColumn(['ocr_text', 'display_text', 'is_public', 'review_status']);
        });

        $this->setDocumentTypes(['id_card', 'degree', 'other']);
    }

    /**
     * Đổi danh sách enum của cột type. MySQL/MariaDB: giữ nguyên câu lệnh MODIFY như trước.
     * Driver khác (SQLite dùng cho phpunit): Blueprint::change() (Laravel 11+ hỗ trợ sẵn, không cần doctrine/dbal).
     */
    private function setDocumentTypes(array $types): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $list = "'".implode("','", $types)."'";
            DB::statement("ALTER TABLE teacher_documents MODIFY type ENUM({$list}) NOT NULL DEFAULT 'other'");

            return;
        }

        Schema::table('teacher_documents', function (Blueprint $table) use ($types) {
            $table->enum('type', $types)->default('other')->change();
        });
    }
};
