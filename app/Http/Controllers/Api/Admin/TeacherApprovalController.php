<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\TeacherProfileController;
use App\Http\Controllers\Controller;
use App\Models\TeacherDocument;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\TeacherApprovalMailer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TeacherApprovalController extends Controller
{
    public function __construct(private NotificationService $notifications)
    {
    }

    // GET /admin/teacher-approvals?status=pending — FR-21: hồ sơ + giấy tờ
    public function index(Request $request, TeacherProfileController $docs)
    {
        $request->validate(['status' => 'nullable|in:pending,approved,rejected']);

        $page = TeacherProfile::with(['user', 'documents'])
            ->where('review_status', $request->query('status', 'pending'))
            ->oldest()
            ->paginate($this->perPage($request));

        $page->getCollection()->transform(function (TeacherProfile $t) use ($request, $docs) {
            $t->user->makeVisible(User::PRIVATE_FIELDS);
            $t->makeVisible(TeacherProfile::PRIVATE_FIELDS);

            return [
                ...$t->toArray(),
                'documents' => $t->documents->map(fn ($d) => $docs->presentDocument($d, $request->user()))->values(),
            ];
        });

        return response()->json($page);
    }

    // POST /admin/teacher-approvals/{teacher}/approve
    public function approve(Request $request, TeacherProfile $teacher)
    {
        // Khóa dòng + kiểm tra lại trạng thái trong transaction: hai admin bấm cùng lúc thì chỉ một người chuyển được => đúng 1 email.
        $teacher = DB::transaction(function () use ($teacher) {
            $t = TeacherProfile::whereKey($teacher->id)->lockForUpdate()->with('user')->firstOrFail();
            abort_if($t->review_status === 'approved', 409, 'Hồ sơ đã được duyệt');
            $t->update(['review_status' => 'approved', 'review_note' => null]);

            return $t;
        });

        $this->notifications->notify(
            $teacher->user,
            'teacher.profile_approved',
            'Hồ sơ gia sư đã được duyệt',
            'Hồ sơ của bạn đã được Admin duyệt. Bạn có thể bắt đầu đăng ký môn dạy ngay.',
            route('teacher.dashboard')
        );

        // Chỉ tới được đây khi hồ sơ vừa chuyển sang approved (409 ở trên chặn lặp) => mỗi lần chuyển gửi đúng 1 mail.
        app(TeacherApprovalMailer::class)->sendApproved($teacher);

        return response()->json($teacher);
    }

    // POST /admin/teacher-approvals/{teacher}/reject  { note } — lý do bắt buộc (10–1000 ký tự), gửi cho gia sư qua thông báo + email
    public function reject(Request $request, TeacherProfile $teacher)
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:10', 'max:1000']]);
        $note = trim($data['note']);
        if (mb_strlen($note) < 10) {
            throw ValidationException::withMessages(['note' => 'Lý do từ chối cần tối thiểu 10 ký tự.']);
        }

        $teacher = DB::transaction(function () use ($teacher, $note) {
            $t = TeacherProfile::whereKey($teacher->id)->lockForUpdate()->with('user')->firstOrFail();
            abort_if($t->review_status === 'rejected', 409, 'Hồ sơ đã bị từ chối trước đó');
            $t->update(['review_status' => 'rejected', 'review_note' => $note]);

            return $t;
        });

        $this->notifications->notify(
            $teacher->user,
            'teacher.profile_rejected',
            'Hồ sơ gia sư bị từ chối',
            $note,
            route('teacher.dashboard')
        );

        app(TeacherApprovalMailer::class)->sendRejected($teacher, $note);

        return response()->json($teacher->makeVisible('review_note'));
    }

    // POST /admin/teacher-documents/{document}/approve { display_text } — chỉ chứng chỉ; sau đó mới hiện công khai (mục 2.5)
    public function approveDocument(Request $request, TeacherDocument $document)
    {
        abort_if($document->type !== 'certificate', 422, 'Chỉ chứng chỉ mới có luồng duyệt riêng');
        $data = $request->validate(['display_text' => 'required|string|max:255']);

        $document->update(['display_text' => $data['display_text'], 'is_public' => true, 'review_status' => 'approved']);

        $this->notifications->notify(
            $document->teacher->user,
            'teacher.certificate_approved',
            'Chứng chỉ đã được duyệt',
            'Chứng chỉ "'.$data['display_text'].'" đã hiển thị trên hồ sơ công khai của bạn.',
            route('teacher.dashboard')
        );

        return response()->json($document->fresh()->makeVisible('ocr_text'));
    }

    // POST /admin/teacher-documents/{document}/reject { note? }
    public function rejectDocument(Request $request, TeacherDocument $document)
    {
        abort_if($document->type !== 'certificate', 422, 'Chỉ chứng chỉ mới có luồng duyệt riêng');
        $data = $request->validate(['note' => 'nullable|string|max:500']);

        $document->update(['is_public' => false, 'display_text' => null, 'review_status' => 'rejected']);

        $this->notifications->notify(
            $document->teacher->user,
            'teacher.certificate_rejected',
            'Chứng chỉ bị từ chối',
            $data['note'] ?? 'Chứng chỉ của bạn chưa được duyệt. Vui lòng tải lại ảnh rõ nét hơn.',
            route('teacher.dashboard')
        );

        return response()->json($document->fresh()->makeVisible('ocr_text'));
    }
}
