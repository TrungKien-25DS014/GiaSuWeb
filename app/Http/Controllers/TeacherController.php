<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseSession;
use App\Models\Enrollment;
use App\Services\TutorDirectoryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class TeacherController extends Controller
{
    /** Số lớp/khóa tối đa hiện ở trang chủ (xem đầy đủ ở /teacher/courses). */
    public const HOME_COURSES_LIMIT = 6;

    /** Số gia sư ở khối "Gia sư nổi bật" và "Danh sách gia sư" trên trang chủ (danh sách đầy đủ ở /tutors). */
    public const HOME_FEATURED_LIMIT = 4;

    /** Số gia sư hiển thị ban đầu để lấp đầy hai hàng trên desktop. */
    public const HOME_TUTORS_VISIBLE_LIMIT = 10;

    /** Số hồ sơ dự phòng để giữ danh sách "Xem thêm" khi đã có gia sư nổi bật. */
    public const HOME_TUTORS_LIMIT = 8;

    /** Số đơn chờ xác nhận hiện trực tiếp trên trang chủ. */
    public const HOME_PENDING_ENROLLMENTS_LIMIT = 4;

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
            ->with([
                'sessions' => fn ($q) => $q
                    ->where('status', 'scheduled')
                    ->where('scheduled_at', '>=', now())
                    ->reorder('scheduled_at'),
                'enrollments' => fn ($q) => $q->whereIn('status', ['active', 'pending_confirmation'])
                    ->with('student:id,full_name,avatar_url')
                    ->latest(),
            ])
            ->orderByRaw("courses.status = 'published' DESC")
            ->latest()
            ->limit(self::HOME_COURSES_LIMIT)
            ->get();

        $pendingQuery = $this->pendingEnrollmentQuery($teacher->id);
        $pendingEnrollmentsTotal = (clone $pendingQuery)->count();
        $pendingOrders = $pendingQuery->latest()->limit(self::HOME_PENDING_ENROLLMENTS_LIMIT)->get();
        $planned = CourseSession::minValidMinutes(); // tra cấu hình 1 lần cho cả calendar

        $monthRatings = $teacher->ratings()->where('month_key', $monthKey)->selectRaw('COUNT(*) as c, AVG(stars) as a')->first();
        $monthRatingCount = (int) ($monthRatings->c ?? 0);

        $featured = $directory->featured($teacher->id, self::HOME_FEATURED_LIMIT);
        $tutorListLimit = max(self::HOME_TUTORS_LIMIT, self::HOME_TUTORS_VISIBLE_LIMIT - $featured->count());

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
                'pending_students' => $pendingEnrollmentsTotal,
            ],
            'myCourses' => $myCourses,
            'totalCourses' => $teacher->courses()->visibleToTeacher()->count(),
            'plannedMinutes' => $planned,
            'pendingOrders' => $pendingOrders,
            'pendingOrdersTotal' => $pendingEnrollmentsTotal,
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
                $tutorListLimit
            ),
            'visibleTutorsLimit' => self::HOME_TUTORS_VISIBLE_LIMIT,
            // Thông báo: cùng quan hệ User::notifications() mà /api/notifications và trang chủ học sinh dùng (tự lọc theo chủ sở hữu).
            'notifications' => $user->notifications()->limit(5)->get(),
            'unreadNotificationsCount' => $user->notifications()->unread()->count(),
            'viewer' => ['role' => 'teacher', 'ownTeacherId' => $teacher->id],
        ]);
    }

    // GET /teacher/enrollments/pending — danh sách đầy đủ các đơn cần xử lý.
    public function pendingEnrollments(Request $request)
    {
        $teacher = $this->teacherOf($request);
        $pendingOrders = $this->pendingEnrollmentQuery($teacher->id)->latest()->paginate(20);

        return view('teacher.pending-enrollments', compact('pendingOrders'));
    }

    private function pendingEnrollmentQuery(string $teacherId): Builder
    {
        return Enrollment::query()
            ->awaitingTeacher()
            ->whereHas('course', fn ($query) => $query->where('teacher_id', $teacherId)->visibleToTeacher())
            ->with([
                'student:id,full_name,avatar_url',
                'course:id,subject,teacher_id',
                'course.sessions' => fn ($query) => $query
                    ->where('status', 'scheduled')
                    ->where('scheduled_at', '>=', now())
                    ->reorder('scheduled_at'),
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
            ->with([
                'sessions' => fn ($q) => $q
                    ->where('status', 'scheduled')
                    ->where('scheduled_at', '>=', now())
                    ->reorder('scheduled_at'),
                'enrollments' => fn ($q) => $q->whereIn('status', ['active', 'pending_confirmation'])
                    ->with('student:id,full_name,avatar_url')
                    ->latest(),
            ])
            ->latest()
            ->paginate(12);

        $pendingEnrollmentsTotal = Enrollment::awaitingTeacher()
            ->whereHas('course', fn ($q) => $q->where('teacher_id', $teacher->id)->visibleToTeacher())
            ->count();

        return view('teacher.courses-index', [
            'courses' => $courses,
            'pendingEnrollmentsTotal' => $pendingEnrollmentsTotal,
            'courseCounts' => [
                'all' => $courses->total(),
                'published' => $teacher->courses()->where('status', 'published')->count(),
                'pending_approval' => $teacher->courses()->where('status', 'draft')->where('approval_status', Course::APPROVAL_PENDING)->count(),
                'closed' => $teacher->courses()->where('status', 'closed')->count(),
            ],
        ]);
    }

    // GET /teacher/courses/{course} — trang chi tiết 1 khóa: học sinh chờ/đang học + buổi live (mục 5.2)
    public function courseShow(Request $request, Course $course)
    {
        abort_if($course->teacher->user_id !== $request->user()->id, 403);

        $course->load(['sessions' => fn ($q) => $q->with('liveSession')->orderBy('scheduled_at')]);
        $pending = $course->enrollments()->awaitingTeacher()->with('student:id,full_name,avatar_url,email')->get();
        $active = $course->enrollments()->whereIn('status', ['active', 'completed'])->with('student:id,full_name,avatar_url,email')->latest()->get();

        return view('teacher.course-detail', compact('course', 'pending', 'active'));
    }

    public function liveRoom(Request $request, Course $course, CourseSession $session)
    {
        abort_if($course->teacher->user_id !== $request->user()->id, 403);
        abort_if($session->course_id !== $course->id, 404);

        return view('teacher.live-room', compact('course', 'session'));
    }
}
