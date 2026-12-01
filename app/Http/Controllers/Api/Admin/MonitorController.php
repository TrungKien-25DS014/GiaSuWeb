<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseSession;
use App\Models\Enrollment;
use App\Models\Post;
use App\Models\StudentAchievement;
use App\Models\SystemConfig;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** FR-24: số liệu tổng quan cho Admin và giám sát các khóa học nghỉ ngang. */
class MonitorController extends Controller
{
    // GET /admin/monitor/summary — số liệu dashboard
    public function summary()
    {
        $today = now();
        $weekStart = $today->copy()->startOfWeek(Carbon::MONDAY);
        $trendStart = $weekStart->copy()->subWeeks(7);
        $missedByWeek = CourseSession::where('status', 'missed')
            ->whereBetween('scheduled_at', [$trendStart, $today->copy()->endOfDay()])
            ->get(['scheduled_at'])
            ->countBy(fn (CourseSession $session) => $session->scheduled_at->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d'));
        $missedSessionsByWeek = collect(range(7, 0))->map(function (int $weeksAgo) use ($weekStart, $missedByWeek) {
            $start = $weekStart->copy()->subWeeks($weeksAgo);

            return [
                'label' => $start->format('d/m'),
                'count' => (int) $missedByWeek->get($start->format('Y-m-d'), 0),
            ];
        })->values();

        $registrationStart = $today->copy()->startOfDay()->subDays(13);
        $registrationCounts = User::whereBetween('created_at', [$registrationStart, $today])
            ->get(['created_at'])
            ->countBy(fn (User $user) => $user->created_at->format('Y-m-d'));
        $registrationsByDay = collect(range(13, 0))->map(function (int $daysAgo) use ($today, $registrationCounts) {
            $date = $today->copy()->startOfDay()->subDays($daysAgo);

            return [
                'day' => $date->dayOfWeek,
                'count' => (int) $registrationCounts->get($date->format('Y-m-d'), 0),
            ];
        })->values();

        $openCoursesBySubject = Course::where('status', 'published')
            ->selectRaw('subject, COUNT(*) as course_count')
            ->groupBy('subject')
            ->orderByDesc('course_count')
            ->get()
            ->map(fn (Course $course) => [
                'subject' => $course->subject,
                'count' => (int) $course->course_count,
            ]);

        $draftCourses = Course::where('status', 'draft')
            ->whereNotIn('approval_status', [Course::APPROVAL_PENDING, Course::APPROVAL_REJECTED]);
        $rejectedCourses = Course::where('status', 'draft')->where('approval_status', Course::APPROVAL_REJECTED);
        $closedCourses = Course::where('status', 'closed');

        $featuredTeachers = TeacherProfile::with('user')
            ->withCount(['courses' => fn ($query) => $query->where('status', 'published')])
            ->where('review_status', 'approved')
            ->whereHas('user', fn ($query) => $query->where('status', 'active'))
            ->orderByDesc('rating_total')
            ->limit(5)
            ->get()
            ->map(fn (TeacherProfile $teacher) => [
                'name' => $teacher->user?->full_name ?? 'Gia sư',
                'subject' => collect(explode(',', (string) $teacher->subjects))->map(fn ($subject) => trim($subject))->filter()->first() ?: 'Chưa cập nhật',
                'courses' => (int) $teacher->courses_count,
                'rating' => (int) $teacher->rating_total,
            ]);

        $recentActivity = collect()
            ->concat(TeacherProfile::with('user')->where('review_status', 'pending')->latest()->limit(5)->get()->map(fn (TeacherProfile $teacher) => [
                'actor' => $teacher->user?->full_name ?? 'Gia sư',
                'action' => 'đã gửi hồ sơ gia sư chờ duyệt',
                'created_at' => $teacher->created_at->toIso8601String(),
            ]))
            ->concat(Course::with('teacher.user')->where('status', 'draft')->where('approval_status', Course::APPROVAL_PENDING)->latest()->limit(5)->get()->map(fn (Course $course) => [
                'actor' => $course->teacher?->user?->full_name ?? 'Gia sư',
                'action' => 'gửi khóa học '.($course->subject ?: 'mới').' chờ duyệt',
                'created_at' => $course->created_at->toIso8601String(),
            ]))
            ->concat(Post::with('author')->where('status', 'pending')->latest()->limit(5)->get()->map(fn (Post $post) => [
                'actor' => $post->author?->full_name ?? 'Người dùng',
                'action' => 'đã gửi bài viết cộng đồng chờ duyệt',
                'created_at' => $post->created_at->toIso8601String(),
            ]))
            ->concat(StudentAchievement::with('student')->where('status', 'pending')->latest()->limit(5)->get()->map(fn (StudentAchievement $achievement) => [
                'actor' => $achievement->student?->full_name ?? 'Học sinh',
                'action' => 'đã gửi yêu cầu thành tích chờ duyệt',
                'created_at' => $achievement->created_at->toIso8601String(),
            ]))
            ->sortByDesc('created_at')
            ->take(5)
            ->values();

        return response()->json([
            'abandoned_courses' => Course::whereNotNull('abandoned_at')->count(),
            // Chỉ số tổng quan khóa học (định nghĩa theo status/approval_status thật trong DB)
            'total_courses' => Course::count(),
            'open_courses' => Course::where('status', 'published')->count(),
            'pending_courses' => Course::where('status', 'draft')->where('approval_status', Course::APPROVAL_PENDING)->count(),
            'rejected_courses' => $rejectedCourses->count(),
            'draft_courses' => $draftCourses->count(),
            'closed_courses' => $closedCourses->count(),
            'missed_sessions' => CourseSession::where('status', 'missed')->count(),
            'abandoned_enrollments' => Enrollment::where('status', 'abandoned')->count(),
            'pending_teachers' => TeacherProfile::where('review_status', 'pending')->count(),
            'pending_posts' => Post::where('status', 'pending')->count(),
            'pending_achievements' => StudentAchievement::where('status', 'pending')->count(),
            'users_total' => User::count(),
            'users_active' => User::where('status', 'active')->count(),
            'online_users' => User::where('status', 'active')->online()->count(),
            'teachers_total' => TeacherProfile::count(),
            'teachers_approved' => TeacherProfile::where('review_status', 'approved')->count(),
            'sessions_total' => CourseSession::count(),
            'sessions_completed' => CourseSession::where('status', 'completed')->count(),
            'sessions_today' => CourseSession::where('status', 'scheduled')
                ->whereBetween('scheduled_at', [$today->copy()->startOfDay(), $today->copy()->endOfDay()])
                ->whereHas('course', fn ($query) => $query->where('status', 'published'))
                ->count(),
            'registrations_by_day' => $registrationsByDay,
            'open_courses_by_subject' => $openCoursesBySubject,
            'featured_teachers' => $featuredTeachers,
            'recent_activity' => $recentActivity,
            'missed_sessions_by_week' => $missedSessionsByWeek,
        ]);
    }

    // GET /admin/monitor/abandoned-courses — khóa nghỉ ngang + khóa đang có dấu hiệu (có buổi bỏ lỡ)
    public function abandonedCourses()
    {
        $threshold = (int) SystemConfig::getValue('abandon_threshold', 3);

        $courses = Course::with('teacher.user')
            ->withCount([
                'sessions as missed_sessions' => fn ($q) => $q->where('status', 'missed'),
                'sessions as total_sessions',
                'enrollments as affected_students' => fn ($q) => $q->where('status', 'abandoned'),
            ])
            ->where(fn ($q) => $q->whereNotNull('abandoned_at')->orWhereHas('sessions', fn ($s) => $s->where('status', 'missed')))
            ->get()
            ->map(function (Course $c) use ($threshold) {
                $c->setAttribute('threshold', $threshold);
                $c->setAttribute('monitor_status', $c->abandoned_at ? 'abandoned' : ($c->missed_sessions >= $threshold ? 'warning' : 'watching'));

                return $c;
            })
            ->sortByDesc('missed_sessions')->values();

        return response()->json($courses);
    }

    // GET /admin/monitor/abandoned-enrollments (giữ tương thích)
    public function abandonedEnrollments(Request $request)
    {
        return response()->json(
            Enrollment::with(['course.teacher.user', 'student'])->where('status', 'abandoned')->latest()->paginate($this->perPage($request))
        );
    }
}
