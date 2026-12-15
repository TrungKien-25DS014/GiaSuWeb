<?php

namespace App\Services;

use App\Models\CourseSession;
use App\Models\Enrollment;
use App\Models\TeacherProfile;
use App\Models\TeacherRating;
use Illuminate\Support\Facades\DB;

class RatingService
{
    public const ELIGIBLE_ENROLLMENT_STATUSES = ['active', 'completed', 'abandoned'];

    /** Một lượt đánh giá cho mỗi buổi live đã kết thúc; điểm cộng dồn vào tổng sao của gia sư. */
    public function addRating(Enrollment $enrollment, CourseSession $session, int $stars, ?string $comment = null): TeacherRating
    {
        $stars = max(1, min(5, $stars));
        abort_if($enrollment->course_id !== $session->course_id, 409, 'Buổi học không thuộc khóa của bạn');
        abort_unless(in_array($enrollment->status, self::ELIGIBLE_ENROLLMENT_STATUSES, true), 409, 'Chưa thể đánh giá');
        abort_unless($session->status === 'completed', 409, 'Chỉ đánh giá sau khi buổi học kết thúc');

        $teacherId = $enrollment->course->teacher_id;

        return DB::transaction(function () use ($enrollment, $session, $teacherId, $stars, $comment) {
            // Serialize ratings for this tutor so the cached total includes every committed rating.
            TeacherProfile::whereKey($teacherId)->lockForUpdate()->firstOrFail();

            abort_if($enrollment->ratings()->where('course_session_id', $session->id)->exists(), 409, 'Bạn đã đánh giá buổi học này');

            $rating = $enrollment->ratings()->create([
                'teacher_id' => $teacherId,
                'course_session_id' => $session->id,
                'stars' => $stars,
                'comment' => $comment,
                'month_key' => $session->scheduled_at->format('Y-m'),
            ]);

            return $rating->setAttribute('teacher_rating_total', $this->recalculateTotal($teacherId));
        }, 3);
    }

    public function recalculateTotal(string $teacherId): int
    {
        $stats = TeacherRating::where('teacher_id', $teacherId)->selectRaw('SUM(stars) AS total, AVG(stars) AS average')->first();
        $total = (int) $stats->total;

        TeacherProfile::whereKey($teacherId)->update([
            'rating_total' => $total,
            'rating_avg_month' => round((float) $stats->average, 2),
        ]);

        return $total;
    }

    public function liftExpiredSuspensions(): int
    {
        return 0;
    }
}
