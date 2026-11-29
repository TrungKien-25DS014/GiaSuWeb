<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseSession;
use App\Models\Enrollment;
use App\Services\TutorDirectoryService;
use Illuminate\Http\Request;

class TeacherController extends Controller
{
    /** Số lớp/khóa tối đa hiện ở trang chủ (xem đầy đủ ở /teacher/courses). */
    public const HOME_COURSES_LIMIT = 6;

    /** Số gia sư ở khối "Gia sư nổi bật" và "Danh sách gia sư" trên trang chủ (danh sách đầy đủ ở /tutors). */
    public const HOME_FEATURED_LIMIT = 4;

    public const HOME_TUTORS_LIMIT = 8;

    /** Số học viên tối đa mỗi nhóm (chờ xác nhận / đang học) hiện ở trang chủ; danh sách đầy đủ ở trang từng lớp. */
    public const HOME_STUDENTS_LIMIT = 6;

    // GET /teacher — trang chủ gia sư (render phía server): thống kê, lớp dạy, lịch dạy, gia sư nổi bật, danh sách gia sư, thông báo.
    // Mọi số liệu lấy từ dữ liệu thật của gia sư đang đăng nhập; bản đồ gia sư không còn ở trang này (dùng danh sách /tutors).
    public function dashboard(Request $request, TutorDirectoryService $directory)
    {
        $user = $request->user();
        $teacher = $this->teacherOf($request);
        $monthKey = now()->format('Y-m');

        // "Buổi sắp tới" và "buổi hôm nay" có MỘT định nghĩa duy nhất (CourseSession::upcomingOf / todayOf), dùng chung với
        // /api/teacher/sessions/upcoming và /calendar. Chỉ tính khóa đang mở.
        $myCourses = $teacher->courses()
            ->visibleToTeacher()
            ->withCount([
                'enrollments as pending_count' => fn ($q) => $q->awaitingTeacher(),
                'enrollments as active_count' => fn ($q) => $q->where('status', 'active'),
                'sessions as completed_sessions' => fn ($q) => $q->where('status', 'completed'),
            ])
            ->orderByRaw("courses.status = 'published' DESC")
            ->latest()
            ->limit(self::HOME_COURSES_LIMIT)
            ->get();

        // Học viên: chờ gia sư xác nhận (cần hành động) và đang học. Chỉ nạp tên + ảnh (không email/SĐT).
        $ownCourses = fn ($q) => $q->where('teacher_id', $teacher->id)->visibleToTeacher();
        $studentQuery = fn (string $status) => Enrollment::query()
            ->where('status', $status)
            ->whereHas('course', $ownCourses)
            ->with(['student:id,full_name,avatar_url', 'course:id,subject'])
            ->latest();
        $pendingStudents = $studentQuery('pending_confirmation')->limit(self::HOME_STUDENTS_LIMIT)->get();
        $activeStudents = $studentQuery('active')->limit(self::HOME_STUDENTS_LIMIT)->get();
        $pendingStudentsTotal = Enrollment::awaitingTeacher()->whereHas('course', $ownCourses)->count();
        $planned = CourseSession::minValidMinutes(); // tra cấu hình 1 lần cho cả calendar

        $monthRatings = $teacher->ratings()->where('month_key', $monthKey)->selectRaw('COUNT(*) as c, AVG(stars) as a')->first();
        $monthRatingCount = (int) ($monthRatings->c ?? 0);

        $featured = $directory->featured($teacher->id, self::HOME_FEATURED_LIMIT);

        return view('teacher.dashboard', [
            'teacherProfile' => $teacher,
            'canTeach' => $teacher->canTeach(),
            'stats' => [
                // Học viên đang học: đếm theo học viên (1 người học 2 khóa chỉ tính 1).
                'active_students' => Enrollment::where('status', 'active')
                    ->whereHas('course', fn ($q) => $q->where('teacher_id', $teacher->id))
                    ->distinct()->count('student_id'),
                'open_courses' => $teacher->courses()->where('status', 'published')->count(),
                'month_rating' => $monthRatingCount > 0 ? round((float) $monthRatings->a, 1) : null,
                'month_rating_count' => $monthRatingCount,
                'upcoming_sessions' => CourseSession::upcomingOf($teacher->id)->count(),
                'sessions_today' => CourseSession::todayOf($teacher->id)->count(),
                'pending_students' => $pendingStudentsTotal,
            ],
            'myCourses' => $myCourses,
            'totalCourses' => $teacher->courses()->visibleToTeacher()->count(),
            'plannedMinutes' => $planned,
            'pendingStudents' => $pendingStudents,
            'activeStudents' => $activeStudents,
            'upcomingSessions' => CourseSession::upcomingOf($teacher->id)->with(['course:id,subject', 'liveSession'])->orderBy('scheduled_at')->limit(5)->get(),
            // Dữ liệu tháng hiện tại cho calendar nhỏ; các tháng khác JS xin qua GET /api/teacher/sessions/calendar.
            'calendarMonth' => $monthKey,
            'calendarSessions' => CourseSession::with(['course:id,subject', 'liveSession'])->ofOpenCoursesOf($teacher->id)
                ->where('status', '!=', 'cancelled')
                ->whereBetween('scheduled_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->orderBy('scheduled_at')->limit(300)->get()
                ->map(fn (CourseSession $s) => $s->toCalendarArray($planned))->values(),
            'featuredTutors' => $featured,
            'tutorList' => $directory->preview(
                array_merge([$teacher->id], $featured->pluck('id')->all()),
                self::HOME_TUTORS_LIMIT
            ),
            // Thông báo: cùng quan hệ User::notifications() mà /api/notifications và trang chủ học sinh dùng (tự lọc theo chủ sở hữu).
            'notifications' => $user->notifications()->limit(5)->get(),
            'unreadNotificationsCount' => $user->notifications()->unread()->count(),
            'viewer' => ['role' => 'teacher', 'ownTeacherId' => $teacher->id],
        ]);
    }

    // GET /teacher/courses — "Khóa dạy của bạn": gộp nav Khóa học + Học sinh cũ, SSR như student.courses (mục 5.1)
    public function coursesIndex(Request $request)
    {
        $teacher = $request->user()->teacherProfile;

        // Gia sư chỉ thấy khóa "Chờ Admin duyệt" / "Đang mở" / "Đã đóng"; khóa nháp và bị từ chối không hiển thị.
        $courses = $teacher->courses()
            ->visibleToTeacher()
            ->withCount([
                'enrollments as pending_count' => fn ($q) => $q->awaitingTeacher(),
                'enrollments as active_count' => fn ($q) => $q->where('status', 'active'),
                'sessions as completed_sessions' => fn ($q) => $q->where('status', 'completed'),
            ])
            ->latest()
            ->paginate(12);

        return view('teacher.courses-index', ['courses' => $courses]);
    }

    // GET /teacher/courses/{course} — trang chi tiết 1 khóa: học sinh chờ/đang học + buổi live (mục 5.2)
    public function courseShow(Request $request, Course $course)
    {
        abort_if($course->teacher->user_id !== $request->user()->id, 403);

        $course->load(['sessions' => fn ($q) => $q->orderBy('scheduled_at')]);
        $pending = $course->enrollments()->awaitingTeacher()->with('student:id,full_name,avatar_url,email')->get();
        $active = $course->enrollments()->whereIn('status', ['active', 'completed'])->with('student:id,full_name,avatar_url,email')->latest()->get();

        return view('teacher.course-detail', compact('course', 'pending', 'active'));
    }
}
