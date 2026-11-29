<?php

namespace App\Console\Commands;

use App\Services\EnrollmentService;
use Illuminate\Console\Command;

/**
 * Tự từ chối những đơn đăng ký còn chờ gia sư xác nhận trong khi khóa học đã bắt đầu.
 */
class ExpireStaleEnrollments extends Command
{
    protected $signature = 'schedule:expire-stale-enrollments';

    protected $description = 'Tự từ chối đơn đăng ký chờ xác nhận khi khóa học đã bắt đầu';

    public function handle(EnrollmentService $enrollments): int
    {
        $rejected = $enrollments->rejectStalePending();

        $this->info("Tự từ chối {$rejected} đơn quá hạn xác nhận.");

        return self::SUCCESS;
    }
}
