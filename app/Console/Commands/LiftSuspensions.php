<?php

namespace App\Console\Commands;

use App\Services\UserSuspensionService;
use Illuminate\Console\Command;

class LiftSuspensions extends Command
{
    protected $signature = 'schedule:lift-suspensions';

    protected $description = 'Mở khóa các tài khoản admin đã hết thời hạn khóa';

    public function handle(UserSuspensionService $adminLocks): int
    {
        // Chỉ còn khóa/quản lý tài khoản do admin. Đánh giá sao không còn làm khóa tài khoản.
        $admin = $adminLocks->liftExpired();
        $this->info("Đã đóng {$admin} đợt khóa của admin.");

        return self::SUCCESS;
    }
}
