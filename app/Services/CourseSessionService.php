<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseSession;
use App\Models\SystemConfig;
use Illuminate\Support\Facades\DB;

/**
 * Vòng đời buổi live: buổi đủ thời lượng -> completed; buổi bị bỏ lỡ -> missed + kiểm tra ngưỡng nghỉ ngang.
 * Một buổi thuộc về CẢ khóa nên xử lý cho MỌI học sinh đang học (active).
 */
class CourseSessionService
{
    public function __construct(protected LiveRecordingCleanupService $recordingCleanup) {}

    /** Buổi live đủ thời lượng: đánh dấu hoàn tất; hết buổi thì kết thúc khóa. */
    public function completeSession(CourseSession $session): bool
    {
        return DB::transaction(function () use ($session) {
            $session = CourseSession::whereKey($session->id)->lockForUpdate()->first();
            if (! $session || $session->status !== 'scheduled') {
                return false; // idempotent: đã xử lý trước đó
            }

            $course = Course::findOrFail($session->course_id);

            $session->update(['status' => 'completed']);
            $this->finalizeCourseIfDone($course);

            return true;
        });
    }

    /** Buổi bị bỏ lỡ: ghi nhận cho từng học sinh; vượt ngưỡng -> nghỉ ngang. */
    public function markMissed(CourseSession $session): bool
    {
        return DB::transaction(function () use ($session) {
            $session = CourseSession::whereKey($session->id)->lockForUpdate()->first();
            if (! $session || $session->status !== 'scheduled') {
                return false;
            }

            $course = Course::findOrFail($session->course_id);
            $enrollments = $this->activeEnrollments($course);

            foreach ($enrollments as $enrollment) {
                $enrollment->increment('missed_session_count');
            }

            $session->update(['status' => 'missed']);

            $threshold = (int) SystemConfig::getValue('abandon_threshold', 3);
            $missed = $course->sessions()->where('status', 'missed')->count();

            if ($missed > $threshold && $enrollments->isNotEmpty()) {
                $this->abandonCourse($course, $enrollments);
            } else {
                $this->finalizeCourseIfDone($course);
            }

            return true;
        });
    }

    /** Nghỉ ngang: ân hạn xem tài liệu cho học sinh, huỷ các buổi chưa dạy, đóng khóa. */
    protected function abandonCourse(Course $course, $enrollments): void
    {
        $graceMonths = (int) SystemConfig::getValue('material_access_grace_months', 2);

        foreach ($enrollments as $enrollment) {
            $enrollment->update([
                'status' => 'abandoned',
                'material_access_expires_at' => now()->addMonths($graceMonths),
            ]);
        }

        $course->sessions()->where('status', 'scheduled')->update(['status' => 'cancelled']);

        $course->update(['status' => 'closed', 'abandoned_at' => now()]);
        $this->purgeRecordingsAfterCommit($course); // khóa kết thúc (kể cả nghỉ ngang) -> xóa recording
    }

    /** Hết buổi cần dạy: học sinh active -> completed, đóng khóa. */
    protected function finalizeCourseIfDone(Course $course): void
    {
        if ($course->sessions()->where('status', 'scheduled')->exists()) {
            return;
        }

        $course->enrollments()->where('status', 'active')->update(['status' => 'completed']);

        $course->update(['status' => 'closed']);
        $this->purgeRecordingsAfterCommit($course); // khóa hoàn tất bình thường -> xóa recording
    }

    /** Xóa file ghi hình trên S3 chỉ SAU KHI transaction commit (rollback thì không mất file; không gọi mạng khi đang giữ khóa DB). */
    protected function purgeRecordingsAfterCommit(Course $course): void
    {
        DB::afterCommit(fn () => $this->recordingCleanup->purgeForCourse($course->fresh() ?? $course));
    }

    protected function activeEnrollments(Course $course)
    {
        return $course->enrollments()->where('status', 'active')->lockForUpdate()->get();
    }
}
