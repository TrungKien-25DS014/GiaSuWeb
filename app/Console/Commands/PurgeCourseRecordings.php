<?php

namespace App\Console\Commands;

use App\Services\LiveRecordingCleanupService;
use Illuminate\Console\Command;

/**
 * Thử lại xóa recording của các khóa đã đóng mà lần xóa trước thất bại (S3 lỗi, app chết giữa chừng...).
 * Idempotent: chạy lại bao nhiêu lần cũng an toàn. Dùng scheduler sẵn có, không cần queue worker.
 */
class PurgeCourseRecordings extends Command
{
    protected $signature = 'schedule:purge-recordings {--limit=100 : Số recording tối đa mỗi lượt}';

    protected $description = 'Thử lại xóa file ghi hình (S3) của các khóa đã kết thúc còn sót recording_url';

    public function handle(LiveRecordingCleanupService $service): int
    {
        $r = $service->purgePending(max(1, (int) $this->option('limit')));

        $this->info("Đã thử {$r['attempted']} recording, còn lại chưa xóa được: {$r['remaining']}.");

        return self::SUCCESS;
    }
}