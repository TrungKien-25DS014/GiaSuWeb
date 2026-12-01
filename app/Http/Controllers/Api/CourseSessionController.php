<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseSession;
use App\Models\Enrollment;
use App\Services\CourseSessionService;
use App\Services\LiveKitService;
use App\Services\LiveSessionService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CourseSessionController extends Controller
{
    public function __construct(
        protected CourseSessionService $sessionService,
        protected LiveSessionService $liveService,
        protected LiveKitService $liveKit,
        protected NotificationService $notifications,
    ) {}

    // FR-18: Teacher bấm "Live" -> mở phiên thật trên LiveKit, cấp token 2 chiều (publish+subscribe) cho gia sư
    public function startLive(Request $request, CourseSession $session)
    {
        $this->authorizeTeacher($request, $session);
        $this->liveKit->ensureConfigured();

        $live = $this->liveService->start($session);

        // identity = email tài khoản gia sư (không dùng UUID nội bộ) — mục 6.3.3, dễ đối chiếu/audit
        $token = $this->liveKit->participantToken($request->user()->email, $live->room_id, $request->user()->full_name);

        // Thông báo cho học sinh đang active của khóa: buổi live vừa bắt đầu (mục 1.3, học sinh #2).
        // NEW-02: chỉ gửi ở lần bắt đầu đầu tiên; gia sư bấm lại để kết nối lại phòng đang mở thì không gửi lại.
        if ($live->wasRecentlyCreated) {
            $session->loadMissing('course');
            Enrollment::where('course_id', $session->course_id)->where('status', 'active')
                ->with('student')->get()->each(function (Enrollment $e) use ($session) {
                    if ($e->student) {
                        $this->notifications->notify(
                            $e->student,
                            'student.live_started',
                            'Buổi live vừa bắt đầu',
                            'Gia sư vừa bắt đầu buổi '.($session->title ? $session->title : "buổi {$session->session_no}")." của khóa {$session->course->subject}.",
                            null
                        );
                    }
                });
        }

        return response()->json([...$live->toArray(), 'livekit_host' => config('services.livekit.host'), 'livekit_token' => $token]);
    }

    // Teacher kết thúc -> tính thời lượng: >= min_session_minutes thì hoàn tất, ngược lại bỏ lỡ
    public function endLive(Request $request, CourseSession $session)
    {
        $this->authorizeTeacher($request, $session);

        return response()->json($this->liveService->end($session));
    }

    // Học sinh (active) vào phòng live đang mở
    public function join(Request $request, CourseSession $session)
    {
        $allowed = Enrollment::where('course_id', $session->course_id)
            ->where('student_id', $request->user()->id)
            ->where('status', 'active')
            ->exists();
        abort_if(! $allowed, 403, 'Bạn không phải học sinh đang học của khóa này');

        $live = $session->liveSession;
        abort_if(! $live || ! $live->isOpen(), 409, 'Buổi live chưa bắt đầu hoặc đã kết thúc');
        $this->liveKit->ensureConfigured();

        // Cấp token LiveKit thật, 2 chiều (kiểu Meet), identity = email tài khoản học sinh đang đăng nhập.
        // Người vào phòng phải xác thực đúng tài khoản đã qua Sanctum + đã active enrollment ở trên,
        // không thể chia sẻ link phòng cho người khác vì token gắn chặt với identity đã xác thực (mục 6.3.4).
        $token = $this->liveKit->participantToken($request->user()->email, $live->room_id, $request->user()->full_name);

        return response()->json([
            'room_id' => $live->room_id,
            'started_at' => $live->started_at,
            'livekit_host' => config('services.livekit.host'),
            'livekit_token' => $token,
        ]);
    }

    // Xem lại buổi live đã ghi hình (mục 6.3.6) — cùng điều kiện quyền như join()
    public function recording(Request $request, CourseSession $session)
    {
        $allowed = Enrollment::where('course_id', $session->course_id)
            ->where('student_id', $request->user()->id)
            ->whereIn('status', ['active', 'completed', 'abandoned'])
            ->exists();
        abort_if(! $allowed, 403, 'Bạn không phải học sinh của khóa này');

        $live = $session->liveSession;
        abort_if(! $live || ! $live->recording_url, 404, 'Buổi này chưa có bản ghi (chưa live, đang xử lý, hoặc đã bị xóa khi khóa học kết thúc)');

        return response()->json(['recording_url' => $live->recording_url]);
    }

    // Gia sư đổi giờ / tiêu đề buổi chưa diễn ra
    public function update(Request $request, CourseSession $session)
    {
        $this->authorizeTeacher($request, $session);
        abort_if($session->status !== 'scheduled', 409, 'Buổi học đã được xử lý, không thể chỉnh sửa');

        $data = $request->validate([
            'scheduled_at' => 'sometimes|required|date|after:now',
            'title' => 'sometimes|nullable|string|max:255',
        ]);

        $session->update($data);

        return response()->json($session->fresh());
    }

    public function storeForCourse(Request $request, Course $course)
    {
        $this->authorizeCourseTeacher($request, $course);

        abort_if($course->status === 'closed', 409, 'Khóa học đã đóng, không thể thêm buổi live.');
        abort_if(
            $course->status === 'draft' && $course->approval_status === Course::APPROVAL_PENDING,
            409,
            'Khóa học đang chờ Admin duyệt nên chưa thể thêm buổi live.'
        );

        $data = $request->validate([
            'scheduled_at' => ['required', 'date', 'after:now'],
            'title' => ['nullable', 'string', 'max:255'],
        ]);

        $session = DB::transaction(function () use ($course, $data) {
            $lockedCourse = Course::query()->whereKey($course->id)->lockForUpdate()->firstOrFail();
            $nextSessionNo = max(
                (int) $lockedCourse->num_live_sessions,
                (int) $lockedCourse->sessions()->max('session_no')
            ) + 1;
            abort_if($nextSessionNo > 100, 409, 'Khóa học đã đạt giới hạn 100 buổi live.');

            $session = $lockedCourse->sessions()->create([
                'session_no' => $nextSessionNo,
                'title' => $data['title'] ?? null,
                'scheduled_at' => $data['scheduled_at'],
                'status' => 'scheduled',
            ]);
            $lockedCourse->update(['num_live_sessions' => $nextSessionNo]);

            return $session;
        });

        if ($request->expectsJson()) {
            return response()->json($session, 201);
        }

        return redirect()
            ->route('teacher.courses.show', ['course' => $course->id])
            ->with('success', "Đã tạo Buổi {$session->session_no}.");
    }

    // Các buổi live sắp tới của gia sư (trang "Học sinh & Buổi học")
    public function upcoming(Request $request)
    {
        $teacherId = $this->teacherOf($request)->id;

        // Định nghĩa "sắp tới" dùng chung với trang chủ và calendar: CourseSession::upcomingOf().
        $sessions = CourseSession::with(['course:id,subject,teacher_id', 'liveSession'])
            ->upcomingOf($teacherId)
            ->when($request->filled('course_id'), fn ($q) => $q->where('course_id', $request->query('course_id')))
            ->orderBy('scheduled_at')
            ->limit(50)
            ->get();

        // 1 query GROUP BY thay vì 1 COUNT cho mỗi buổi (N+1).
        $counts = Enrollment::whereIn('course_id', $sessions->pluck('course_id')->unique())->where('status', 'active')
            ->selectRaw('course_id, count(*) as c')->groupBy('course_id')->pluck('c', 'course_id');
        $sessions->each(function (CourseSession $s) use ($counts) {
            $s->setAttribute('active_students', (int) ($counts[$s->course_id] ?? 0));
            $state = $s->scheduleState();
            $s->setAttribute('state', $state);
            $s->setAttribute('state_label', CourseSession::scheduleStateLabel($state));
        });

        return response()->json($sessions);
    }

    // GET /teacher/sessions/calendar?month=YYYY-MM — lịch dạy theo tháng của gia sư đang đăng nhập (calendar nhỏ ở trang chủ gia sư).
    // Khác /sessions/upcoming ở chỗ trả cả buổi đã hoàn tất/bỏ lỡ và cho phép chọn tháng bất kỳ; cùng quy tắc "khóa đang mở"
    // (CourseSession::ofOpenCoursesOf) nên không hiện buổi của khóa chờ duyệt / bị từ chối / nháp / đã đóng.
    public function calendar(Request $request)
    {
        $data = $request->validate(['month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']]);
        $teacherId = $this->teacherOf($request)->id;

        $start = Carbon::createFromFormat('!Y-m', $data['month'])->startOfMonth();
        $end = (clone $start)->endOfMonth();
        $planned = CourseSession::minValidMinutes(); // tra cấu hình 1 lần cho cả tháng

        $sessions = CourseSession::with(['course:id,subject', 'liveSession'])
            ->ofOpenCoursesOf($teacherId)
            ->where('status', '!=', 'cancelled')
            ->whereBetween('scheduled_at', [$start, $end])
            ->orderBy('scheduled_at')
            ->limit(300)
            ->get();

        return response()->json([
            'month' => $data['month'],
            'sessions' => $sessions->map(fn (CourseSession $s) => $s->toCalendarArray($planned))->values(),
        ]);
    }

    // POST /course-sessions/:id/complete — Admin ép xử lý thủ công (scheduler vẫn là đường chính)
    public function complete(CourseSession $session)
    {
        $this->sessionService->completeSession($session);

        return response()->json($session->fresh());
    }

    // POST /course-sessions/:id/mark-missed
    public function markMissed(CourseSession $session)
    {
        $this->sessionService->markMissed($session);

        return response()->json($session->fresh());
    }

    protected function authorizeTeacher(Request $request, CourseSession $session): void
    {
        abort_if($session->course->teacher->user_id !== $request->user()->id, 403, 'Không phải khóa học của bạn');
    }

    protected function authorizeCourseTeacher(Request $request, Course $course): void
    {
        abort_if($course->teacher?->user_id !== $request->user()->id, 403, 'Không phải khóa học của bạn');
    }
}
