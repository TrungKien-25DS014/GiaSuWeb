<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\LiveSession;
use App\Models\StudentAchievement;
use App\Models\TeacherDocument;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Services\GeminiOcrService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class TeacherProfileController extends Controller
{
    // GET /teacher/profile — hồ sơ của chính gia sư (kèm trạng thái được phép dạy)
    public function show(Request $request)
    {
        $teacher = $this->teacherOf($request);
        $teacher->makeVisible(TeacherProfile::PRIVATE_FIELDS)->load('documents');

        return response()->json([
            ...$teacher->toArray(),
            'can_teach' => $teacher->canTeach(),
        ]);
    }

    // PUT /teacher/profile — FR-14: cập nhật hồ sơ gia sư
    public function update(Request $request)
    {
        $teacher = $this->teacherOf($request);

        $data = $request->validate([
            'bio' => 'sometimes|nullable|string|max:5000',
            'experience' => 'sometimes|nullable|string|max:2000',
            'subjects' => 'sometimes|nullable|string|max:255',
            'experience_years' => 'sometimes|nullable|integer|between:0,60',
        ]);

        $teacher->update($data);

        return $this->show($request);
    }

    // PATCH /teacher/profile-full — lưu gộp User + TeacherProfile trong 1 transaction (mục 2.3): lỗi ở đâu rollback hết
    public function updateFull(Request $request)
    {
        $teacher = $this->teacherOf($request);

        $data = $request->validate([
            'full_name' => 'sometimes|required|string|max:255',
            'phone' => 'sometimes|nullable|string|max:20',
            'avatar_url' => 'sometimes|nullable|url|max:2048',
            'birth_year' => 'sometimes|nullable|integer|between:1900,'.now()->year,
            'bio' => 'sometimes|nullable|string|max:5000',
            'experience' => 'sometimes|nullable|string|max:2000',
            'subjects' => 'sometimes|nullable|string|max:255',
            'experience_years' => 'sometimes|nullable|integer|between:0,60',
        ]);

        $userFields = array_intersect_key($data, array_flip(['full_name', 'phone', 'avatar_url', 'birth_year']));
        $profileFields = array_diff_key($data, $userFields);

        DB::transaction(function () use ($request, $teacher, $userFields, $profileFields) {
            if ($userFields) {
                $request->user()->update($userFields);
            }
            if ($profileFields) {
                $teacher->update($profileFields);
            }
        });

        return response()->json([
            'user' => $request->user()->fresh()->toOwnerArray(),
            'profile' => $this->show($request)->getData(true),
        ]);
    }

    // GET /teachers/{teacherProfile} — trang công khai của gia sư (không lộ thông tin liên hệ)
    public function publicShow(TeacherProfile $teacherProfile)
    {
        $teacherProfile->load('user');
        abort_if(! $teacherProfile->isApproved() || ! $teacherProfile->user->isActive(), 404);

        $teacherProfile->load(['courses' => fn ($q) => $q->where('status', 'published')
            ->select('id', 'teacher_id', 'subject', 'description', 'num_live_sessions', 'max_students')]);

        $isLive = LiveSession::whereNull('ended_at')->whereNotNull('started_at')
            ->whereHas('courseSession.course', fn ($q) => $q->where('teacher_id', $teacherProfile->id))->exists();

        return response()->json([
            ...$teacherProfile->toArray(),
            'rating_count' => $teacherProfile->ratings()->count(),
            'students_taught' => Enrollment::whereIn('status', ['active', 'completed', 'abandoned'])
                ->whereHas('course', fn ($q) => $q->where('teacher_id', $teacherProfile->id))->count(),
            'is_online' => (bool) $teacherProfile->location()->where('is_online', true)
                ->where('updated_at', '>=', now()->subMinutes((int) config('giasu.location_stale_minutes')))->exists(),
            'is_live' => $isLive,
            // Vị trí chỉ trả khi có toạ độ thật VÀ được phép công khai (giasu.map_show_offline) — dùng cho bản đồ mini trong hồ sơ
            'public_location' => $teacherProfile->publicLocation(),
            // Số thành tích học sinh đã được Admin duyệt gắn với gia sư này
            'achievements_count' => StudentAchievement::where('teacher_id', $teacherProfile->id)->where('status', 'approved')->count(),
            // Chỉ dòng tóm tắt đã Admin duyệt (vd "TOEIC: 800"); ảnh gốc không bao giờ công khai (mục 2.5)
            'certificates' => $teacherProfile->documents()->where('type', 'certificate')
                ->where('is_public', true)->where('review_status', 'approved')->pluck('display_text')->filter()->values(),
        ]);
    }

    // GET /teacher/reviews — nhận xét học sinh dành cho gia sư (công khai theo teacher_id ở publicReviews)
    public function publicReviews(Request $request, TeacherProfile $teacherProfile)
    {
        abort_if(! $teacherProfile->isApproved(), 404);

        $reviews = $teacherProfile->ratings()->whereNotNull('comment')->latest()
            ->select('id', 'teacher_id', 'stars', 'comment', 'month_key', 'created_at')
            ->paginate($this->perPage($request, 10));

        return response()->json($reviews);
    }

    // ----- Hồ sơ giấy tờ (CCCD, bằng cấp) – FR-14 / FR-21 -----

    public function documents(Request $request)
    {
        $docs = $this->teacherOf($request)->documents()->latest()->get();

        return response()->json($docs->map(fn (TeacherDocument $d) => $this->presentDocument($d, $request->user()))->values());
    }

    public function uploadDocument(Request $request)
    {
        $teacher = $this->teacherOf($request);

        $data = $request->validate([
            'type' => 'required|in:id_card,degree,certificate,other',
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        abort_if($teacher->documents()->count() >= 10, 422, 'Tối đa 10 giấy tờ');

        $file = $request->file('file');
        $storedPath = $file->store("teacher-documents/{$teacher->id}", 'local');
        try {
            $doc = $teacher->documents()->create([
                'type' => $data['type'],
                'original_name' => $file->getClientOriginalName(),
                'path' => $storedPath,
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
            ]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($storedPath); // không để file mồ côi nếu ghi DB lỗi
            throw $e;
        }

        // Chứng chỉ: Gemini đọc ảnh -> gợi ý {"topic","score"} cho Admin (mục 2.5). KHÔNG tự public.
        if ($data['type'] === 'certificate') {
            $doc->update(['ocr_text' => null, 'review_status' => 'pending', 'is_public' => false]);

            app(NotificationService::class)->notifyAdmins(
                'admin.certificate_pending',
                'Chứng chỉ gia sư mới cần duyệt',
                ($request->user()->full_name).' vừa tải lên 1 chứng chỉ.',
                null
            );

            // OCR chạy SAU KHI đã trả response (không chặn PHP worker tới 25s, không cần queue worker trên XAMPP).
            // Kết quả được ghi vào ocr_text khi xong; Admin thấy gợi ý khi mở hồ sơ duyệt.
            if (str_starts_with((string) $file->getMimeType(), 'image/')) {
                $docId = $doc->id;
                dispatch(function () use ($docId) {
                    $d = TeacherDocument::find($docId);
                    if (! $d) {
                        return;
                    }
                    $ocr = app(GeminiOcrService::class)->extractCertificateInfo(Storage::disk('local')->path($d->path), (string) $d->mime_type);
                    if ($ocr) {
                        $d->update(['ocr_text' => $ocr]);
                    }
                })->afterResponse();
            }
        }

        return response()->json($this->presentDocument($doc->fresh(), $request->user()), 201);
    }

    public function deleteDocument(Request $request, TeacherDocument $document)
    {
        $teacher = $this->teacherOf($request);
        abort_if($document->teacher_id !== $teacher->id, 403);

        // Xóa bản ghi trước, file sau (DB lỗi thì file còn nguyên).
        $path = $document->path;
        $document->delete();
        Storage::disk('local')->delete($path);

        return response()->json(['message' => 'Đã xóa giấy tờ']);
    }

    // Tải giấy tờ qua URL ký tạm thời: chỉ chủ hồ sơ và admin
    public function documentFile(Request $request, TeacherDocument $document)
    {
        $user = User::find($request->query('u'));
        abort_if(! $user || ! $user->isActive()
            || ($user->role !== 'admin' && $document->teacher->user_id !== $user->id), 403);
        abort_if(! Storage::disk('local')->exists($document->path), 404);

        return response()->file(Storage::disk('local')->path($document->path), [
            'Content-Type' => $document->mime_type ?? 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.addslashes($document->original_name).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function presentDocument(TeacherDocument $doc, User $viewer): array
    {
        // Admin cần xem gợi ý OCR thô để đối chiếu khi duyệt chứng chỉ (mục 2.5); chính gia sư/học sinh không cần.
        if ($viewer->role === 'admin') {
            $doc->makeVisible('ocr_text');
        }

        return [
            ...$doc->toArray(),
            'url' => URL::temporarySignedRoute('teacher-documents.file', now()->addMinutes(30), ['document' => $doc->id, 'u' => $viewer->id]),
        ];
    }
}
