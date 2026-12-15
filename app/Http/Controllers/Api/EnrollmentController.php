<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseSession;
use App\Models\Enrollment;
use App\Services\EnrollmentService;
use App\Services\NotificationService;
use App\Services\RatingService;
use Illuminate\Http\Request;

class EnrollmentController extends Controller
{
    public function __construct(protected EnrollmentService $enrollments, protected NotificationService $notifications) {}

    // FR-8: học sinh đăng ký khóa học -> chờ gia sư xác nhận
    public function store(Request $request)
    {
        $data = $request->validate(['course_id' => 'required|uuid|exists:courses,id']);

        $course = Course::with('teacher.user')->findOrFail($data['course_id']);
        $enrollment = $this->enrollments->enroll($request->user(), $course);

        if ($course->teacher?->user) {
            $this->notifications->notify(
                $course->teacher->user,
                'teacher.enrollment_pending',
                'Có học sinh mới chờ xác nhận',
                $request->user()->full_name.' đã đăng ký khóa '.$course->subject.'.',
                route('teacher.courses.show', ['course' => $course->id])
            );
        }

        return response()->json($enrollment->load('course:id,subject'), 201);
    }

    // FR-5: Khóa học của tôi
    public function myCourses(Request $request)
    {
        $enrollments = Enrollment::with(['course.teacher.user', 'course.sessions'])
            ->where('student_id', $request->user()->id)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->latest()
            ->get()
            ->each(function (Enrollment $e) {
                $sessions = $e->course->sessions;
                $e->setAttribute('progress', [
                    'total' => $sessions->count(),
                    'completed' => $sessions->where('status', 'completed')->count(),
                    'missed' => $sessions->where('status', 'missed')->count(),
                ]);
            });

        return response()->json($enrollments);
    }

    // Chi tiết 1 khóa đã đăng ký (trang "khóa học chi tiết"): lịch live + quyền xem tài liệu
    public function show(Request $request, Enrollment $enrollment)
    {
        $user = $request->user();
        $isStudent = $enrollment->student_id === $user->id;
        $isTeacher = $enrollment->course->teacher->user_id === $user->id;
        abort_if(! $isStudent && ! $isTeacher && $user->role !== 'admin', 403);

        $enrollment->load(['course.teacher.user', 'course.sessions.liveSession', 'student']);

        $planned = CourseSession::minValidMinutes(); // tra 1 lần cho cả danh sách buổi
        $hideRecording = $isStudent && ! $isTeacher;

        $ratings = $isStudent ? $enrollment->ratings()->whereNotNull('course_session_id')->pluck('stars', 'course_session_id') : collect();
        $canRate = $isStudent && in_array($enrollment->status, RatingService::ELIGIBLE_ENROLLMENT_STATUSES, true);
        $enrollment->course->sessions->each(function ($s) use ($planned, $hideRecording, $isStudent, $ratings, $canRate) {
            $s->setAttribute('is_live_now', (bool) $s->liveSession?->isOpen());
            // Bổ sung cho giao diện học sinh (chỉ thêm trường, không đổi trường cũ).
            $s->setAttribute('has_recording', $s->hasRecording());
            // Học sinh xem bản ghi qua GET /course-sessions/{id}/recording (có kiểm tra trạng thái đăng ký),
            // nên không trả recording_url trong chi tiết ghi danh (tránh lộ cho đăng ký chưa được xác nhận).
            if ($hideRecording) {
                $s->liveSession?->makeHidden(['recording_url', 'egress_id']);
            }
            $s->setAttribute('display_status', $s->displayStatus());
            $s->setAttribute('ends_at', $s->endsAt($planned)->toIso8601String());
            $s->setAttribute('display_minutes', $s->displayMinutes($planned));
            $s->setAttribute('duration_estimated', $s->isDurationEstimated());
            if ($isStudent) {
                $ratedStars = $ratings->get($s->id);
                $s->setAttribute('rated_stars', $ratedStars);
                $s->setAttribute('can_rate', $canRate && $s->status === 'completed' && $ratedStars === null);
            }
        });

        $enrollment->setAttribute('can_view_materials', $enrollment->canViewMaterials());

        return response()->json($enrollment);
    }

    // FR-17: gia sư xem học sinh đang chờ xác nhận
    public function pendingForTeacher(Request $request)
    {
        $request->validate(['course_id' => 'nullable|uuid']);

        return $this->listForTeacher($request, 'pending_confirmation');
    }

    // Tab "Đang học" / "Nghỉ ngang" / ... của gia sư — hỗ trợ lọc theo course_id cho trang chi tiết khóa (mục 5.2)
    public function teacherEnrollments(Request $request)
    {
        $request->validate([
            'status' => 'nullable|in:pending_confirmation,active,rejected,abandoned,completed',
            'course_id' => 'nullable|uuid',
        ]);

        return $this->listForTeacher($request, $request->query('status'));
    }

    // POST /enrollments/:id/confirm
    public function confirm(Request $request, Enrollment $enrollment)
    {
        $this->authorizeTeacher($request, $enrollment);

        $result = $this->enrollments->confirm($enrollment);
        $this->notifyStudent($enrollment, 'student.enrollment_confirmed', 'Đăng ký khóa học đã được xác nhận',
            'Gia sư đã xác nhận đăng ký khóa '.$enrollment->course->subject.'. Bạn có thể vào học ngay.');

        return response()->json($result);
    }

    // POST /enrollments/:id/reject
    public function reject(Request $request, Enrollment $enrollment)
    {
        $this->authorizeTeacher($request, $enrollment);

        $result = $this->enrollments->reject($enrollment);
        $this->notifyStudent($enrollment, 'student.enrollment_rejected', 'Đăng ký khóa học bị từ chối',
            'Gia sư đã từ chối đăng ký khóa '.$enrollment->course->subject.'.');

        return response()->json($result);
    }

    protected function notifyStudent(Enrollment $enrollment, string $type, string $title, string $body): void
    {
        $enrollment->loadMissing('student', 'course');
        if ($enrollment->student) {
            $this->notifications->notify($enrollment->student, $type, $title, $body, route('student.courses'));
        }
    }

    protected function authorizeTeacher(Request $request, Enrollment $enrollment): void
    {
        abort_if($enrollment->course->teacher->user_id !== $request->user()->id, 403, 'Không phải khóa học của bạn');
    }

    protected function listForTeacher(Request $request, ?string $status)
    {
        $teacherId = $this->teacherOf($request)->id;

        $enrollments = Enrollment::with(['student', 'course:id,subject,teacher_id'])
            ->whereHas('course', fn ($q) => $q->where('teacher_id', $teacherId))
            ->where('status', '!=', 'cancelled')
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($request->filled('course_id'), fn ($q) => $q->where('course_id', $request->query('course_id')))
            ->latest()
            ->paginate($this->perPage($request));

        return response()->json($enrollments);
    }
}
