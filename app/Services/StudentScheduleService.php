<?php

namespace App\Services;

use App\Models\CourseSession;
use App\Models\Enrollment;
use App\Models\TeacherRating;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Thời khóa biểu của học sinh: các buổi livestream (course_sessions) thuộc khóa học sinh đã đăng ký.
 *  - Lịch khóa đang học, chờ xác nhận và các buổi đã hoàn tất của khóa đã kết thúc.
 *  - Chỉ dữ liệu của đúng học sinh truyền vào; chỉ truy vấn buổi trong khoảng đang xem; eager loading nên không N+1.
 *  - Không đổi CourseSession::toCalendarArray() (phía gia sư dùng); dữ liệu ở đây là mảng riêng cho học sinh.
 */
class StudentScheduleService
{
    /** Thời lượng dự kiến (min_session_minutes), tra 1 lần cho mỗi request để không bị N+1. */
    private ?int $planned = null;

    private function planned(): int
    {
        return $this->planned ??= CourseSession::minValidMinutes();
    }

    /** Chuẩn hóa ngày bất kỳ (Y-m-d) về [Thứ Hai 00:00, Thứ Hai tuần sau 00:00) theo múi giờ ứng dụng. null/sai định dạng -> tuần hiện tại. */
    public function weekRange(?string $date): array
    {
        $tz = config('app.timezone');
        $day = null;
        if ($date !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            try {
                $parsed = Carbon::createFromFormat('Y-m-d', $date, $tz);
                $day = $parsed && $parsed->format('Y-m-d') === $date ? $parsed->startOfDay() : null;
            } catch (\Throwable) {
                $day = null;
            }
        }
        $start = ($day ?? Carbon::now($tz))->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();

        return [$start, $start->copy()->addWeek()];
    }

    /** Toàn bộ dữ liệu cho trang/endpoint: tuần đang xem + buổi tiếp theo + cờ "đã có đăng ký nào chưa". */
    public function payload(User $student, ?string $week): array
    {
        [$from, $to] = $this->weekRange($week);
        $enrollments = $this->enrollments($student);

        return [
            'week_start' => $from->format('Y-m-d'),
            'week_end' => $to->copy()->subDay()->format('Y-m-d'),
            'prev_week' => $from->copy()->subWeek()->format('Y-m-d'),
            'next_week' => $to->format('Y-m-d'),
            'today' => Carbon::now(config('app.timezone'))->format('Y-m-d'),
            'timezone' => config('app.timezone'),
            'has_enrollments' => $enrollments->isNotEmpty(),
            'sessions' => $this->sessionsBetween($enrollments, $from, $to),
            'next_session' => $this->nextSession($enrollments),
        ];
    }

    /** Đăng ký của học sinh, ưu tiên đăng ký active nếu có nhiều bản ghi cho một khóa. */
    public function enrollments(User $student): Collection
    {
        return Enrollment::query()
            ->where('student_id', $student->id)
            ->whereIn('status', [...RatingService::ELIGIBLE_ENROLLMENT_STATUSES, 'pending_confirmation'])
            ->get(['id', 'course_id', 'student_id', 'status'])
            ->sortBy(fn (Enrollment $e) => $e->status === 'active' ? 1 : 0)
            ->keyBy('course_id');
    }

    /** Các buổi có scheduled_at trong [from, to), đã sắp theo giờ, đã gắn cờ trùng lịch. */
    public function sessionsBetween(Collection $enrollments, Carbon $from, Carbon $to): array
    {
        if ($enrollments->isEmpty()) {
            return [];
        }

        $sessions = CourseSession::query()
            ->whereIn('course_id', $enrollments->keys()->all())
            ->where(function ($query) use ($enrollments) {
                $currentCourseIds = $enrollments->whereIn('status', ['active', 'pending_confirmation'])->keys()->all();
                $query->whereIn('course_id', $currentCourseIds)->orWhere('status', 'completed');
            })
            ->where('scheduled_at', '>=', $from)
            ->where('scheduled_at', '<', $to)
            ->with(['course:id,teacher_id,subject', 'course.teacher:id,user_id,rating_total', 'course.teacher.user:id,full_name', 'liveSession'])
            ->orderBy('scheduled_at')
            ->orderBy('session_no')
            ->get();

        $ratings = TeacherRating::whereIn('enrollment_id', $enrollments->pluck('id'))
            ->whereIn('course_session_id', $sessions->modelKeys())
            ->get(['enrollment_id', 'course_session_id', 'stars'])
            ->groupBy('enrollment_id')
            ->map(fn (Collection $rows) => $rows->pluck('stars', 'course_session_id'));

        $items = $sessions->map(function (CourseSession $session) use ($enrollments, $ratings) {
            $enrollment = $enrollments->get($session->course_id);

            return $this->present($session, $enrollment, $ratings->get($enrollment->id)?->get($session->id));
        });

        return $this->markConflicts($items->all());
    }

    /**
     * Buổi tiếp theo của khóa ĐANG HỌC (active): ưu tiên buổi đang live, sau đó buổi chưa diễn ra gần nhất.
     * Lấy dư theo cửa sổ auto_close để buổi live kéo dài vẫn được thấy.
     */
    public function nextSession(Collection $enrollments): ?array
    {
        $activeIds = $enrollments->filter(fn (Enrollment $e) => $e->status === 'active')->keys()->all();
        if (! $activeIds) {
            return null;
        }

        $window = max((int) config('giasu.live.missed_buffer_minutes', 180), (int) config('giasu.live.auto_close_minutes', 300));

        $candidates = CourseSession::query()
            ->whereIn('course_id', $activeIds)
            ->where('status', 'scheduled')
            ->where('scheduled_at', '>=', now()->subMinutes($window))
            ->with(['course:id,teacher_id,subject', 'course.teacher:id,user_id,rating_total', 'course.teacher.user:id,full_name', 'liveSession'])
            ->orderBy('scheduled_at')
            ->limit(10)
            ->get()
            ->filter(fn (CourseSession $s) => in_array($s->displayStatus(), ['live', 'upcoming'], true));

        $pick = $candidates->first(fn (CourseSession $s) => $s->displayStatus() === 'live') ?? $candidates->first();

        return $pick ? $this->present($pick, $enrollments->get($pick->course_id)) : null;
    }

    /** Dạng gọn gửi cho trình duyệt. Chỉ trường cần hiển thị, không lộ recording_url hay dữ liệu người khác. */
    public function present(CourseSession $s, ?Enrollment $enrollment, ?int $ratedStars = null): array
    {
        $status = $s->displayStatus();
        $start = $s->scheduled_at->copy()->timezone(config('app.timezone'));
        $end = $s->endsAt($this->planned())->timezone(config('app.timezone'));

        return [
            'id' => $s->id,
            'enrollment_id' => $enrollment?->id,
            'course_id' => $s->course_id,
            'subject' => $s->course?->subject,
            'teacher_name' => $s->course?->teacher?->user?->full_name,
            'teacher_rating_total' => (int) ($s->course?->teacher?->rating_total ?? 0),
            'session_no' => $s->session_no,
            'title' => $s->title,
            'start' => $start->toIso8601String(),
            'end' => $end->toIso8601String(),
            'day' => $start->format('Y-m-d'),
            'start_time' => $start->format('H:i'),
            'end_time' => $end->format('H:i'),
            'minutes' => $s->displayMinutes($this->planned()),
            'duration_estimated' => $s->isDurationEstimated(),
            'status' => $status,
            'status_label' => CourseSession::displayStatusLabel($status),
            'pending' => $enrollment?->status === 'pending_confirmation',
            'has_recording' => $s->hasRecording(),
            'rated_stars' => $ratedStars,
            'can_rate' => $status === 'completed'
                && in_array($enrollment?->status, RatingService::ELIGIBLE_ENROLLMENT_STATUSES, true)
                && $ratedStars === null,
            'conflict' => false,
            'course_url' => $enrollment ? route('student.courses.show', $enrollment->id) : null,
        ];
    }

    /** Gắn conflict=true cho các buổi còn hiệu lực (chưa diễn ra / đang live) của HAI KHÓA KHÁC NHAU chồng giờ nhau. */
    private function markConflicts(array $items): array
    {
        // $items đã sắp theo giờ bắt đầu
        $idx = [];
        foreach ($items as $i => $item) {
            if (in_array($item['status'], ['upcoming', 'live'], true)) {
                $idx[] = [$i, strtotime($item['start']), strtotime($item['end'])];
            }
        }

        $n = count($idx);
        for ($a = 0; $a < $n; $a++) {
            for ($b = $a + 1; $b < $n; $b++) {
                if ($idx[$b][1] >= $idx[$a][2]) {
                    break; // buổi b (và các buổi sau) bắt đầu sau khi buổi a kết thúc
                }
                if ($items[$idx[$a][0]]['course_id'] !== $items[$idx[$b][0]]['course_id']) {
                    $items[$idx[$a][0]]['conflict'] = true;
                    $items[$idx[$b][0]]['conflict'] = true;
                }
            }
        }

        return $items;
    }
}
