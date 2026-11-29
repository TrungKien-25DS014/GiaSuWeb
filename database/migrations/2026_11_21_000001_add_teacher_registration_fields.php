<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Đăng ký gia sư mở rộng (R3):
 *  - teacher_profiles.experience: mô tả kinh nghiệm dạng văn bản (cột experience_years cũ giữ nguyên).
 *  - teacher_documents.type thêm giá trị 'cv' (ảnh CV).
 * An toàn khi chạy lại (kiểm tra tồn tại) và chạy được cả MySQL/MariaDB lẫn SQLite (bộ test), cùng cách làm của migration 000028.
 */
return new class extends Migration
{
    private const TYPES = ['id_card', 'degree', 'certificate', 'other'];

    public function up(): void
    {
        if (! Schema::hasColumn('teacher_profiles', 'experience')) {
            Schema::table('teacher_profiles', function (Blueprint $table) {
                $table->text('experience')->nullable()->after('bio');
            });
        }

        if (! $this->hasCvType()) {
            $this->setDocumentTypes([...self::TYPES, 'cv']);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('teacher_profiles', 'experience')) {
            Schema::table('teacher_profiles', function (Blueprint $table) {
                $table->dropColumn('experience');
            });
        }

        DB::table('teacher_documents')->where('type', 'cv')->update(['type' => 'other']); // không để dữ liệu 'cv' mồ côi khi thu hẹp enum
        $this->setDocumentTypes(self::TYPES);
    }

    /** MySQL/MariaDB: đọc định nghĩa cột. Driver khác: luôn false (lệnh đổi enum an toàn khi chạy lại). */
    private function hasCvType(): bool
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return false;
        }

        $col = DB::selectOne("SHOW COLUMNS FROM teacher_documents LIKE 'type'");

        return $col && str_contains((string) ($col->Type ?? $col->type ?? ''), "'cv'");
    }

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
