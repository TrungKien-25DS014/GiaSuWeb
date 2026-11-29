<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StudentAchievement;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class AchievementController extends Controller
{
    // GET /achievements — thành tích của chính học sinh (mọi trạng thái)
    public function index(Request $request)
    {
        return response()->json(
            StudentAchievement::with('teacher.user')->where('student_id', $request->user()->id)->latest()->paginate($this->perPage($request))
        );
    }

    // GET /achievements/public — bảng vinh danh công khai (chỉ thành tích đã duyệt)
    public function publicIndex(Request $request)
    {
        return response()->json(
            StudentAchievement::with(['student:id,full_name,avatar_url', 'teacher.user'])
                ->where('status', 'approved')->latest('reviewed_at')->paginate($this->perPage($request))
        );
    }

    // GET /achievements/students/{user} — public, không cần auth. Dùng bởi modal chi tiết trong
    // bảng xếp hạng học sinh (resources/views/achievement/index.blade.php, mục 5.1/6).
    public function publicStudentShow(User $user)
    {
        abort_if($user->role !== 'student', 404);

        $achievements = StudentAchievement::with('teacher.user:id,full_name')
            ->where('student_id', $user->id)
            ->where('status', 'approved')
            ->latest('reviewed_at')
            ->get()
            ->map(fn (StudentAchievement $a) => [
                'level' => $a->level,
                'description' => $a->description,
                'evidence_url' => $a->evidence_url,
                'reviewed_at' => $a->reviewed_at,
                'teacher_name' => $a->teacher?->user?->full_name,
            ]);

        return response()->json([
            'id' => $user->id,
            'full_name' => $user->full_name,
            'avatar_url' => $user->avatar_url,
            'achievements' => $achievements,
        ]);
    }

    // POST /achievements — FR-10: học sinh gửi thành tích chờ duyệt
    public function store(Request $request)
    {
        $data = $request->validate([
            'level' => ['required', 'string', 'max:100', Rule::in(StudentAchievement::EVIDENCE_TYPES)],
            'description' => 'nullable|string|min:30|max:2000',
            'evidence_url' => 'nullable|url:http,https|max:2048',
            'evidence_image' => 'nullable|file|image|mimes:jpg,jpeg,png,webp|max:5120',
            'teacher_id' => 'nullable|uuid|exists:teacher_profiles,id',
        ]);

        // Ảnh minh chứng lưu disk riêng tư giống form web (không công khai trực tiếp).
        $path = $request->hasFile('evidence_image') ? $request->file('evidence_image')->store('achievement-evidence') : null;

        try {
            $achievement = StudentAchievement::create([
                ...collect($data)->except('evidence_image')->all(),
                'evidence_image_path' => $path,
                'student_id' => $request->user()->id,
                'status' => 'pending',
            ]);
        } catch (\Throwable $e) {
            if ($path) {
                Storage::delete($path);
            }
            throw $e;
        }

        // Giống web: báo Admin có thành tích chờ duyệt.
        app(NotificationService::class)->notifyAdmins(
            'admin.achievement_pending', 'Có thành tích học sinh chờ duyệt', $request->user()->full_name.' vừa gửi 1 thành tích.', null
        );

        return response()->json($achievement, 201);
    }
}