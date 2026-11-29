<?php

namespace App\Http\Controllers;

use App\Models\Enrollment;
use App\Models\StudentAchievement;
use App\Services\PublicContentService;
use App\Services\StudentScheduleService;
use App\Services\TeacherMapService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection as SupportCollection;

class StudentController extends Controller
{
    /** Các môn học hiện có trong bộ lọc tag (đồng bộ với map-filters ở home/index.blade.php). */
    public const SUBJECTS = ['Toán', 'Tiếng Anh', 'Lập trình', 'Vật lý'];

    /** Số khóa tối đa nạp cho tab "Khóa học gợi ý" ở trang chủ (xem đầy đủ ở /student/courses). */
    public const SUGGESTED_LIMIT = 24;

    // GET /student — trang chủ học sinh (render hoàn toàn phía server)
    public function dashboard(Request $request, PublicContentService $content, TeacherMapService $map)
    {
        $user = $request->user();

        // Giống bản đồ trang chủ khách: gồm cả gia sư ngoại tuyến (marker đỏ); danh sách "online" chỉ tính is_online_now.
        $locations = $map->locations(['include_offline' => true]);
        $onlineLocations = $locations->where('is_online_now', true)->values();

        $enrollments = Enrollment::with(['course' => fn ($q) => $q->withCount('materials'), 'course.teacher.user', 'course.sessions'])
            ->where('student_id', $user->id)->latest()->get()
            ->each(fn (Enrollment $e) => $e->setAttribute('progress', $this->sessionProgress($e->course->sessions)));

        $achievements = StudentAchievement::where('student_id', $user->id)->latest()->limit(8)->get();

        // "Tiếp nối hành trình học tập": chỉ khóa học học viên thực sự có quyền truy cập / đang chờ gia sư xác nhận.
        // Ưu tiên: đang học -> chờ xác nhận -> đã hoàn tất / nghỉ ngang còn hạn xem tài liệu (sortBy ổn định, giữ thứ tự mới nhất).
        $priority = ['active' => 0, 'pending_confirmation' => 1];
        $journey = $enrollments
            ->filter(fn (Enrollment $e) => $e->course !== null
                && ($e->status !== 'abandoned' ? in_array($e->status, ['active', 'pending_confirmation', 'completed'], true) : $e->canViewMaterials()))
            ->sortBy(fn (Enrollment $e) => $priority[$e->status] ?? 2)
            ->take(3)
            ->values()
            ->each(function (Enrollment $e) {
                $sessions = $e->course->sessions;
                $e->setAttribute('next_session', $sessions->where('status', 'scheduled')->sortBy('session_no')->first());
                $e->setAttribute('last_session', $sessions->where('status', 'completed')->sortByDesc('session_no')->first());
            });

        // Tab "Đang học": đúng các đăng ký status = active của học sinh đang đăng nhập (enrollments đã lọc theo student_id ở trên).
        $learning = $enrollments
            ->filter(fn (Enrollment $e) => $e->status === 'active' && $e->course !== null)
            ->values()
            ->each(function (Enrollment $e) {
                $sessions = $e->course->sessions;
                $e->setAttribute('next_session', $sessions->where('status', 'scheduled')->sortBy('session_no')->first());
                $e->setAttribute('last_session', $sessions->where('status', 'completed')->sortByDesc('session_no')->first());
            });

        // Tab "Khóa học gợi ý": khóa published chưa đăng ký (trùng quy tắc chặn đăng ký trùng của EnrollmentService).
        // Lấy dư 1 bản ghi để biết còn khóa ngoài giới hạn hay không.
        $registeredIds = $enrollments->whereIn('status', ['pending_confirmation', 'active', 'completed'])->pluck('course_id')->all();
        $suggestedAll = $content->suggestedCourses($registeredIds, self::SUGGESTED_LIMIT + 1);

        $weekStart = now()->startOfWeek();

        return view('student.dashboard', [
            'teacherLocations' => $locations,
            'onlineTeacherIds' => $onlineLocations->pluck('teacher_id')->all(),
            'liveTeacherIds' => $locations->where('is_live', true)->pluck('teacher_id')->all(),
            // Lưới gia sư thay cho bản đồ lớn: đúng 10 gia sư ngẫu nhiên đủ điều kiện công khai
            'tutors' => $content->randomTutors(10),
            'featuredCourses' => $content->featuredCourses(3),
            'enrollments' => $enrollments,
            'journey' => $journey,
            'learning' => $learning,
            'pendingCoursesCount' => $enrollments->where('status', 'pending_confirmation')->count(),
            'suggestedCourses' => $suggestedAll->take(self::SUGGESTED_LIMIT)->values(),
            'suggestedHasMore' => $suggestedAll->count() > self::SUGGESTED_LIMIT,
            'continueTarget' => $this->continueTarget($enrollments),
            'activeCoursesCount' => $enrollments->where('status', 'active')->count(),
            // Tổng thời lượng các buổi live đã hoàn tất trong tuần (Thứ Hai -> nay) của khóa học học viên đang học / đã hoàn tất.
            'weeklyStudyMinutes' => (int) $enrollments
                ->whereIn('status', ['active', 'completed'])
                ->flatMap(fn (Enrollment $e) => $e->course->sessions)
                ->filter(fn ($s) => $s->status === 'completed' && $s->scheduled_at && $s->scheduled_at->between($weekStart, now()))
                ->sum('duration_minutes'),
            // Hệ thống chưa có cơ chế ghi nhận chuỗi ngày học / điểm XP (không có cột, bảng hay service) -> để null, view hiển thị "Chưa có dữ liệu".
            'studyStreakDays' => null,
            'xpPoints' => null,
            'achievements' => $achievements,
            'approvedAchievementsCount' => $achievements->where('status', 'approved')->count(),
            // Thông báo: dùng đúng quan hệ User::notifications() mà /api/notifications đang dùng (tự lọc theo chủ sở hữu).
            'notifications' => $user->notifications()->limit(5)->get(),
            'unreadNotificationsCount' => $user->notifications()->unread()->count(),
        ]);
    }

    /**
     * Khóa học để nút "Tiếp tục học" trên banner dẫn tới: khóa đang học có buổi live sắp tới gần nhất,
     * nếu không có buổi sắp tới thì khóa đang học mới đăng ký nhất. Trả về null khi không có khóa đang học.
     */
    private function continueTarget(Collection|SupportCollection $enrollments): ?Enrollment
    {
        $active = $enrollments->filter(fn (Enrollment $e) => $e->status === 'active' && $e->course !== null);

        $withUpcoming = $active
            ->map(fn (Enrollment $e) => [$e, $e->course->sessions->where('status', 'scheduled')->sortBy('scheduled_at')->first()])
            ->filter(fn (array $pair) => $pair[1] !== null)
            ->sortBy(fn (array $pair) => $pair[1]->scheduled_at)
            ->first();

        return $withUpcoming ? $withUpcoming[0] : $active->first();
    }

    // GET /student/courses/{enrollment} — chi tiết khóa đã ghi danh. Chỉ chủ đơn mới được xem (Laravel quyết định, không phải JS).
    public function courseShow(Request $request, Enrollment $enrollment)
    {
        abort_if($enrollment->student_id !== $request->user()->id, 403);

        return view('student.course-detail', ['enrollment' => $enrollment]);
    }

    // GET /student/courses — toàn bộ khóa học published trên hệ thống, lọc theo môn học + trạng thái đăng ký.
    public function courses(Request $request, PublicContentService $content, StudentScheduleService $schedule)
    {
        $user = $request->user();

        $subject = in_array($request->query('subject'), self::SUBJECTS, true) ? $request->query('subject') : '';
        $enrolled = in_array($request->query('enrolled'), ['yes', 'no'], true) ? $request->query('enrolled') : '';

        // Ghi danh hiện có của học sinh, keyBy course_id để tra cứu O(1) khi render từng pane.
        $myEnrollments = Enrollment::with(['course' => fn ($q) => $q->withCount('materials'), 'course.sessions'])
            ->where('student_id', $user->id)
            ->get()
            ->keyBy('course_id');

        $query = $content->publishedCoursesQuery();

        if ($subject !== '') {
            $query->where('subject', $subject);
        }

        if ($enrolled === 'yes') {
            $query->whereIn('id', $myEnrollments->keys()->all());
        } elseif ($enrolled === 'no') {
            $query->whereNotIn('id', $myEnrollments->keys()->all());
        }

        $courses = $query->latest()->paginate(10)->appends(array_filter([
            'subject' => $subject,
            'enrolled' => $enrolled,
        ]));

        $courses->getCollection()->each(function ($course) use ($myEnrollments) {
            $enrollment = $myEnrollments->get($course->id);
            $course->setAttribute('enrollment', $enrollment);
            if ($enrollment) {
                $course->setAttribute('progress', $this->sessionProgress($enrollment->course->sessions));
                // Dòng gọn trên thẻ khóa: buổi tiếp theo + số tài liệu (chỉ dữ liệu của chính học sinh này).
                $course->setAttribute('next_session', $enrollment->course->sessions->where('status', 'scheduled')->sortBy('scheduled_at')->first());
                $course->setAttribute('materials_total', (int) ($enrollment->course->materials_count ?? 0));
            }
        });

        return view('student.courses', [
            'courses' => $courses,
            'subjects' => self::SUBJECTS,
            'subject' => $subject,
            'enrolled' => $enrolled,
            'schedulePayload' => $schedule->payload($request->user(), $request->query('week')),
            'activeTab' => $request->query('tab', $request->filled('week') ? 'schedule' : 'courses'),
        ]);
    }

    /** Tổng/đã học/bỏ lỡ buổi live của 1 khóa, dùng cho cả teaser dashboard và trang /student/courses. */
    private function sessionProgress(Collection|SupportCollection $sessions): array
    {
        return [
            'total' => $sessions->count(),
            'completed' => $sessions->where('status', 'completed')->count(),
            'missed' => $sessions->where('status', 'missed')->count(),
        ];
    }
}