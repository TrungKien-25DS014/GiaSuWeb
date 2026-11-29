<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\StudentAchievement;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AchievementApprovalController extends Controller
{
    public function __construct(private NotificationService $notifications) {}

    // FR-22: kiểm duyệt thành tích
    public function index(Request $request)
    {
        $request->validate(['status' => 'nullable|in:pending,approved,rejected']);

        return response()->json(
            StudentAchievement::with(['student:id,full_name,avatar_url', 'teacher.user'])
                ->where('status', $request->query('status', 'pending'))
                ->oldest()
                ->paginate($this->perPage($request))
        );
    }

    // Ảnh minh chứng là file riêng tư: chỉ Admin (route nằm trong nhóm role:admin) xem được khi xét duyệt.
    public function evidenceImage(StudentAchievement $achievement)
    {
        $path = $achievement->getRawOriginal('evidence_image_path');
        abort_if(! $path || ! Storage::exists($path), 404);

        return Storage::response($path, null, ['Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function approve(StudentAchievement $achievement)
    {
        return $this->decide($achievement, 'approved', 'student.achievement_approved', 'Thành tích đã được duyệt', 'Thành tích của bạn đã được Admin duyệt và hiển thị công khai.');
    }

    public function reject(StudentAchievement $achievement)
    {
        return $this->decide($achievement, 'rejected', 'student.achievement_rejected', 'Thành tích bị từ chối', 'Thành tích bạn gửi chưa được Admin duyệt.');
    }

    /**
     * Đổi trạng thái duyệt trong transaction có khóa dòng. Idempotent: bấm lại/2 admin cùng bấm một quyết định thì KHÔNG
     * gửi thông báo trùng và KHÔNG ghi đè reviewed_at (reviewed_at là tie-break của bảng xếp hạng học sinh).
     * Đổi quyết định (vd đã duyệt -> từ chối để gỡ) vẫn được phép như trước.
     */
    protected function decide(StudentAchievement $achievement, string $status, string $type, string $title, string $body)
    {
        $changed = DB::transaction(function () use (&$achievement, $status) {
            $achievement = StudentAchievement::whereKey($achievement->id)->lockForUpdate()->firstOrFail();
            if ($achievement->status === $status) {
                return false;
            }
            $achievement->update(['status' => $status, 'reviewed_at' => now()]);

            return true;
        });

        if ($changed) {
            $this->notifyStudent($achievement, $type, $title, $body);
        }

        return response()->json($achievement->fresh());
    }

    protected function notifyStudent(StudentAchievement $achievement, string $type, string $title, string $body): void
    {
        $student = $achievement->student()->first();
        if ($student) {
            $this->notifications->notify($student, $type, $title, $body, route('achievements'));
        }
    }
}
