<?php

namespace App\Console\Commands;

use App\Services\RatingService;
use App\Services\UserSuspensionService;
use Illuminate\Console\Command;

class LiftSuspensions extends Command
{
    protected $signature = 'schedule:lift-suspensions';

    protected $description = 'Mở khóa các tài khoản đã hết thời hạn khóa (khóa của admin và khóa tự động theo rating)';

    public function handle(UserSuspensionService $adminLocks, RatingService $ratingService): int
    {
        // Thứ tự quan trọng: xử lý khóa của admin TRƯỚC để mail "đã mở khóa" không bị bỏ sót khi hai loại khóa cùng hết hạn.
        $admin = $adminLocks->liftExpired();
        $rating = $ratingService->liftExpiredSuspensions();

        $this->info("Đã đóng {$admin} đợt khóa của admin và mở khóa {$rating} đợt khóa theo rating.");

        return self::SUCCESS;
    }
}
