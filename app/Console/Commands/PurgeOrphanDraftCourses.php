<?php

namespace App\Console\Commands;

use App\Models\Course;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Dọn các khóa "bản nháp mồ côi" do luồng tạo khóa nhiều bước cũ để lại: status = draft, approval_status = none,
 * chưa có đăng ký nào. Mặc định chỉ LIỆT KÊ; thêm --force để xóa (kèm buổi học, tài liệu và file trên disk).
 * Khóa chờ duyệt và khóa bị từ chối KHÔNG bị đụng tới (Admin vẫn cần).
 *
 *   php artisan courses:purge-orphan-drafts            # chỉ liệt kê
 *   php artisan courses:purge-orphan-drafts --force    # hỏi xác nhận rồi xóa
 *   php artisan courses:purge-orphan-drafts --force --yes   # xóa luôn, không hỏi
 */
class PurgeOrphanDraftCourses extends Command
{
    protected $signature = 'courses:purge-orphan-drafts {--force : Thực sự xóa (mặc định chỉ liệt kê)} {--yes : Không hỏi lại khi dùng --force}';

    protected $description = 'Liệt kê / xóa các khóa nháp mồ côi (draft + chưa gửi duyệt + chưa có đăng ký)';

    public function handle(): int
    {
        $courses = Course::query()
            ->with(['teacher.user:id,full_name', 'materials:id,course_id,file_path'])
            ->withCount(['sessions', 'enrollments'])
            ->where('status', 'draft')
            ->where('approval_status', Course::APPROVAL_NONE)
            ->whereDoesntHave('enrollments')
            ->orderBy('created_at')
            ->get();

        if ($courses->isEmpty()) {
            $this->info('Không có khóa nháp mồ côi nào.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Môn', 'Gia sư', 'Số buổi', 'Tài liệu', 'Tạo lúc'],
            $courses->map(fn (Course $c) => [
                $c->id, $c->subject, $c->teacher?->user?->full_name ?? '—', $c->sessions_count, $c->materials->count(), $c->created_at?->format('d/m/Y H:i'),
            ])->all()
        );
        $this->line("Tổng: {$courses->count()} khóa.");

        if (! $this->option('force')) {
            $this->comment('Chưa xóa gì. Chạy lại với --force để xóa các khóa trên.');

            return self::SUCCESS;
        }

        if (! $this->option('yes') && ! $this->confirm('Xóa vĩnh viễn các khóa trên (kèm buổi học, tài liệu, file)?')) {
            $this->comment('Đã hủy, không xóa gì.');

            return self::SUCCESS;
        }

        $deleted = 0;
        foreach ($courses as $course) {
            $filePaths = $course->materials->pluck('file_path')->filter()->all();

            DB::transaction(function () use ($course) {
                $course->materials()->delete();
                $course->sessions()->delete();
                $course->delete();
            });

            // File chỉ xóa SAU khi DB đã xóa thành công: lỗi DB thì file còn nguyên, không có bản ghi trỏ vào file đã mất.
            foreach ($filePaths as $path) {
                Storage::disk('local')->delete($path);
            }
            Storage::disk('public')->deleteDirectory("courses/{$course->id}");
            $deleted++;
        }

        $this->info("Đã xóa {$deleted} khóa nháp mồ côi.");

        return self::SUCCESS;
    }
}
