<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\SystemConfig;
use App\Models\TeacherProfile;
use App\Models\TeacherRating;
use App\Models\TeacherSuspension;
use App\Models\UserSuspension;
use Illuminate\Support\Facades\DB;

/**
 * UC "Tính rating tháng & khóa tài khoản gia sư" (mục 4.2 / sequence 7.4).
 * Công thức khóa (đã chốt): so_ngay = 90 - [(so_sao_trung_binh - 1) * 60], áp dụng khi trung bình trong [1, 2]
 * => 1 sao = 90 ngày, 2 sao = 30 ngày (min/max chỉnh được ở system_configs).
 */
class RatingService
{
    /** 1 học sinh chấm 1 lần / khóa học / tháng – chấm lại trong tháng thì cập nhật, không nhân đôi. */
    public function addRating(Enrollment $enrollment, int $stars, ?string $comment = null): TeacherRating
    {
        $stars = max(1, min(5, $stars));
        $monthKey = now()->format('Y-m');
        $teacherId = $enrollment->course->teacher_id;

        $rating = TeacherRating::updateOrCreate(
            ['enrollment_id' => $enrollment->id, 'month_key' => $monthKey],
            ['teacher_id' => $teacherId, 'stars' => $stars, 'comment' => $comment]
        );

        $this->recalculateMonthAverage($teacherId, $monthKey);

        return $rating;
    }

    public function recalculateMonthAverage(string $teacherId, string $monthKey): float
    {
        $avg = (float) TeacherRating::where('teacher_id', $teacherId)
            ->where('month_key', $monthKey)
            ->avg('stars');

        if ($avg > 0) {
            TeacherProfile::whereKey($teacherId)->update(['rating_avg_month' => round($avg, 2)]);
        }

        return $avg;
    }

    /** Scheduler đầu tháng: khóa gia sư có trung bình tháng vừa kết thúc rơi vào 1..2 sao. */
    public function calculateSuspensionsForMonth(string $monthKey): int
    {
        $count = 0;

        // 1 query GROUP BY thay vì AVG riêng cho từng gia sư (N+1).
        $averages = TeacherRating::where('month_key', $monthKey)
            ->selectRaw('teacher_id, avg(stars) as avg_stars')
            ->groupBy('teacher_id')
            ->get()
            ->filter(fn ($r) => (float) $r->avg_stars >= 1 && (float) $r->avg_stars <= 2);

        foreach ($averages as $row) {
            if ($this->suspendTeacher($row->teacher_id, $monthKey, (float) $row->avg_stars)) {
                $count++;
            }
        }

        return $count;
    }

    public static function suspensionDays(float $avgRating): int
    {
        $minDays = (int) SystemConfig::getValue('suspension_min_days', 30);
        $maxDays = (int) SystemConfig::getValue('suspension_max_days', 90);

        $days = $maxDays - (($avgRating - 1) * ($maxDays - $minDays));

        return (int) round(max($minDays, min($maxDays, $days)));
    }

    /** @return bool false nếu tháng này đã khóa rồi (scheduler chạy lại) */
    protected function suspendTeacher(string $teacherId, string $monthKey, float $avgRating): bool
    {
        return DB::transaction(function () use ($teacherId, $monthKey, $avgRating) {
            if (TeacherSuspension::where('teacher_id', $teacherId)->where('month_key', $monthKey)->exists()) {
                return false;
            }

            $teacher = TeacherProfile::with('user')->findOrFail($teacherId);

            TeacherSuspension::create([
                'teacher_id' => $teacherId,
                'month_key' => $monthKey,
                'avg_rating' => round($avgRating, 2),
                'suspended_from' => now(),
                'suspended_until' => now()->addDays(self::suspensionDays($avgRating)),
            ]);

            // Không ghi đè trạng thái banned; thu hồi token để khóa có hiệu lực ngay lập tức.
            if ($teacher->user->status === 'active') {
                $teacher->user->update(['status' => 'suspended']);
            }
            $teacher->user->tokens()->delete();

            $days = self::suspensionDays($avgRating);
            $ns = app(NotificationService::class);
            $ns->notify($teacher->user, 'teacher.suspended', 'Tài khoản bị tạm khóa',
                "Điểm sao trung bình tháng {$monthKey} là ".round($avgRating, 2)." nên tài khoản bị tạm khóa {$days} ngày.", null);
            $ns->notifyAdmins('admin.teacher_suspended', 'Gia sư bị tự động khóa',
                $teacher->user->full_name." bị khóa {$days} ngày do rating thấp ({$monthKey}).", null);

            return true;
        });
    }

    /** Mở khóa các gia sư đã hết hạn khóa. */
    public function liftExpiredSuspensions(): int
    {
        $count = 0;

        // get() thay vì each(): each() phân trang theo offset và sẽ bỏ sót bản ghi khi ta đổi chính cột lifted_at đang lọc.
        // Tập gia sư còn bị khóa bởi bản ghi chưa hết hạn: 1 query thay vì 1 query cho mỗi bản ghi.
        $stillSuspendedIds = TeacherSuspension::whereNull('lifted_at')->where('suspended_until', '>', now())
            ->pluck('teacher_id')->flip();
        // Phần 4 / R3.7: tài khoản đang bị ADMIN khóa còn hiệu lực (có thời hạn chưa tới, hoặc vĩnh viễn) thì KHÔNG được mở ở đây.
        // Đợt khóa rating vẫn được đóng (lifted_at) bình thường; khi khóa admin hết hạn, job của admin sẽ mở tài khoản.
        $adminLockedIds = UserSuspension::effective()->pluck('user_id')->flip();

        TeacherSuspension::whereNull('lifted_at')->where('suspended_until', '<=', now())->with('teacher.user')->get()->each(function ($s) use (&$count, $stillSuspendedIds, $adminLockedIds) {
            $user = $s->teacher?->user;
            if (! $user) {
                $s->update(['lifted_at' => now()]);
                $count++;

                return;
            }
            $stillSuspended = $stillSuspendedIds->has($s->teacher_id);

            if ($user->status === 'suspended' && ! $stillSuspended && ! $adminLockedIds->has($user->id)) {
                $user->update(['status' => 'active']);
            }
            $s->update(['lifted_at' => now()]);
            $count++;
        });

        return $count;
    }
}
