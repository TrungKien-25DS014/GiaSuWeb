<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Admin: danh sách TOÀN BỘ khóa học (phân trang 10/trang ở backend, tìm theo tên, lọc trạng thái), xem chi tiết,
 * duyệt / từ chối khóa học gửi duyệt. Giá khóa học không có vì chức năng thanh toán đã được gỡ (migration 000030).
 */
class CourseApprovalController extends Controller
{
    public const PER_PAGE = 10;

    public function __construct(private NotificationService $notifications) {}

    // GET /admin/courses?q=&status=draft|pending_approval|rejected|published|closed&page=
    public function index(Request $request)
    {
        $request->validate([
            'status' => 'nullable|in:'.implode(',', Course::REVIEW_STATES),
            'q' => 'nullable|string|max:100',
        ]);

        $page = Course::query()
            ->with('teacher.user:id,full_name')
            ->withCount([
                'enrollments as students_count' => fn ($q) => $q->whereIn('status', ['active', 'completed']),
                'enrollments as pending_enrollments' => fn ($q) => $q->where('status', 'pending_confirmation'),
            ])
            ->when($request->filled('q'), fn ($q) => $q->where('courses.subject', 'like', '%'.addcslashes($request->q, '%_\\').'%'))
            ->reviewState($request->query('status'))
            ->latest('courses.created_at')->orderBy('courses.id')
            ->paginate(self::PER_PAGE); // cố định 10 — không nhận per_page từ client

        $page->getCollection()->each(fn (Course $c) => $c->setAttribute('review_state', $c->reviewState()));

        return response()->json($page);
    }

    // GET /admin/courses/{course}
    public function show(Course $course)
    {
        $course->load([
            'teacher.user', 'reviewer:id,full_name',
            'sessions' => fn ($q) => $q->orderBy('session_no'),
            'enrollments' => fn ($q) => $q->with('student:id,full_name')->latest()->limit(50),
        ]);
        $course->teacher->makeVisible(TeacherProfile::PRIVATE_FIELDS);
        $course->teacher->user->makeVisible(User::PRIVATE_FIELDS);
        $course->setAttribute('review_state', $course->reviewState());

        return response()->json($course);
    }

    // POST /admin/courses/{course}/approve
    public function approve(Request $request, Course $course)
    {
        $course = DB::transaction(function () use ($request, $course) {
            $c = Course::whereKey($course->id)->lockForUpdate()->with('teacher.user')->firstOrFail();

            abort_if($c->teacher->user_id === $request->user()->id, 403, 'Không thể duyệt khóa học của chính mình');
            $this->assertPending($c);
            abort_unless($c->teacher->canTeach(), 409, 'Hồ sơ gia sư chưa được duyệt hoặc tài khoản đang bị khóa');
            abort_if($c->hasStarted(), 409, 'Lịch buổi đầu tiên đã qua. Hãy từ chối để gia sư cập nhật lịch rồi gửi duyệt lại');

            $c->update([
                'status' => 'published',
                'approval_status' => Course::APPROVAL_APPROVED,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
            ]);

            return $c;
        });

        $this->notifications->notify($course->teacher->user, 'teacher.course_approved', 'Khóa học đã được duyệt',
            'Khóa "'.$course->subject.'" đã được duyệt và hiển thị công khai.', route('teacher.courses.show', $course->id));

        return response()->json($course->fresh());
    }

    // POST /admin/courses/{course}/reject { reason }
    public function reject(Request $request, Course $course)
    {
        $data = $request->validate(['reason' => 'required|string|min:5|max:1000']);

        $course = DB::transaction(function () use ($request, $course, $data) {
            $c = Course::whereKey($course->id)->lockForUpdate()->with('teacher.user')->firstOrFail();

            abort_if($c->teacher->user_id === $request->user()->id, 403, 'Không thể xử lý khóa học của chính mình');
            $this->assertPending($c);

            $c->update([
                'approval_status' => Course::APPROVAL_REJECTED,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => $data['reason'],
            ]);

            return $c;
        });

        $this->notifications->notify($course->teacher->user, 'teacher.course_rejected', 'Khóa học bị từ chối',
            'Khóa "'.$course->subject.'" chưa được duyệt. Lý do: '.$data['reason'], route('teacher.courses.show', $course->id));

        // Gia sư không còn thấy khóa bị từ chối trong danh sách của mình, nên báo thêm qua email (lỗi mail chỉ ghi log).
        app(\App\Services\TeacherApprovalMailer::class)->sendCourseRejected($course, $data['reason']);

        return response()->json($course->fresh());
    }

    /** Chỉ khóa nháp đang ở trạng thái chờ duyệt mới được xử lý (chặn duyệt lặp / sai bước). */
    private function assertPending(Course $c): void
    {
        abort_if($c->status !== 'draft' || $c->approval_status !== Course::APPROVAL_PENDING, 409,
            'Khóa học không ở trạng thái chờ duyệt (có thể đã được xử lý trước đó)');
    }
}
