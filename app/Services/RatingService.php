<?php

namespace App\Services;

use App\Models\CourseSession;
use App\Models\Enrollment;
use App\Models\TeacherProfile;
use App\Models\TeacherRating;

class RatingService
{
    /** Một lượt đánh giá cho mỗi buổi live đã kết thúc; điểm cộng dồn vào tổng sao của gia sư. */
    public function addRating(Enrollment $enrollment, CourseSession $session, int $stars, ?string $comment = null): TeacherRating
    {
        $stars = max(1, min(5, $stars));
        abort_if($enrollment->course_id !== $session->course_id, 409, 'Buổi học không thuộc khóa của bạn');
        abort_unless(in_array($enrollment->status, ['active', 'completed', 'abandoned'], true), 409, 'Chưa thể đánh giá');
        abort_unless($session->status === 'completed', 409, 'Chỉ đánh giá sau khi buổi học kết thúc');

        $existing = TeacherRating::where('enrollment_id', $enrollment->id)
            ->where('course_session_id', $session->id)
            ->exists();
        abort_if($existing, 409, 'Bạn đã đánh giá buổi học này');

        $rating = TeacherRating::create([
            'teacher_id' => $enrollment->course->teacher_id,
            'enrollment_id' => $enrollment->id,
            'course_session_id' => $session->id,
            'stars' => $stars,
            'comment' => $comment,
            'month_key' => $session->scheduled_at->format('Y-m'),
        ]);

        $this->recalculateTotal($enrollment->course->teacher_id);

        return $rating;
    }

    public function recalculateTotal(string $teacherId): int
    {
        $total = (int) TeacherRating::where('teacher_id', $teacherId)->sum('stars');
        $average = (float) TeacherRating::where('teacher_id', $teacherId)->avg('stars');

        TeacherProfile::whereKey($teacherId)->update([
            'rating_total' => $total,
            'rating_avg_month' => round($average, 2),
        ]);

        return $total;
    }

    public function liftExpiredSuspensions(): int
    {
        return 0;
    }
}
