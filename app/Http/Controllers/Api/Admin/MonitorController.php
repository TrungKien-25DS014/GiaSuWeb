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
use Illuminate\Http\Request;

/** FR-24: số liệu tổng quan cho Admin và giám sát các khóa học nghỉ ngang. */
class MonitorController extends Controller
{
    // GET /admin/monitor/summary — số liệu dashboard
    public function summary()
    {
        return response()->json([
            'abandoned_courses' => Course::whereNotNull('abandoned_at')->count(),
            // Chỉ số tổng quan khóa học (định nghĩa theo status/approval_status thật trong DB)
            'total_courses' => Course::count(),
            'open_courses' => Course::where('status', 'published')->count(),
            'pending_courses' => Course::where('status', 'draft')->where('approval_status', Course::APPROVAL_PENDING)->count(),
            'missed_sessions' => CourseSession::where('status', 'missed')->count(),
            'abandoned_enrollments' => Enrollment::where('status', 'abandoned')->count(),
            'pending_teachers' => TeacherProfile::where('review_status', 'pending')->count(),
            'pending_posts' => Post::where('status', 'pending')->count(),
            'pending_achievements' => StudentAchievement::where('status', 'pending')->count(),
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
