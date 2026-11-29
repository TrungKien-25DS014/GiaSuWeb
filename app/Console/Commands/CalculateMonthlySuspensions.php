<?php

namespace App\Console\Commands;

use App\Services\RatingService;
use Illuminate\Console\Command;

/**
 * Chạy 00:05 ngày đầu mỗi tháng: tính rating trung bình THÁNG VỪA KẾT THÚC và khóa gia sư có TB 1-2 sao.
 */
class CalculateMonthlySuspensions extends Command
{
    protected $signature = 'schedule:calc-monthly-suspensions {--month= : Tháng cần tính (Y-m), mặc định là tháng trước}';

    protected $description = 'Tính rating trung bình tháng và tạm khóa tài khoản gia sư rating thấp';

    public function handle(RatingService $ratingService): int
    {
        $monthKey = $this->option('month') ?: now()->subMonthNoOverflow()->format('Y-m');
        $count = $ratingService->calculateSuspensionsForMonth($monthKey);
        $this->info("Tháng {$monthKey}: đã khóa {$count} tài khoản gia sư do rating thấp.");

        return self::SUCCESS;
    }
}
