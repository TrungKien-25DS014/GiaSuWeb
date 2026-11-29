<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseMaterial;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * FR-13 / FR-16 / NFR-4: upload & phân phối tài liệu/video.
 *  - Tài liệu: tải được. Video: chỉ phát trực tuyến (inline), không có link tải.
 *  - File lưu ở disk PRIVATE, chỉ truy cập qua URL ký tạm thời cấp cho người có quyền.
 * Lưu ý: không DRM nào ngăn được người dùng cố tình ghi lại video; NFR-4 là "không cung cấp chức năng tải".
 */
class CourseMaterialController extends Controller
{
    public const DOC_MIMES = 'pdf,doc,docx,ppt,pptx,xls,xlsx,txt,zip,rar,png,jpg,jpeg';

    public const VIDEO_MIMES = 'mp4,webm,mov,mkv';

    // FR-16: Teacher upload file HOẶC gắn link ngoài (YouTube unlisted, Drive...)
    public function store(Request $request, Course $course)
    {
        abort_if($course->teacher->user_id !== $request->user()->id, 403, 'Không phải khóa học của bạn');

        $type = $request->input('type');
        $data = $request->validate([
            'type' => 'required|in:document,video',
            'title' => 'nullable|string|max:255',
            'file_url' => 'nullable|url:http,https|max:2048|required_without:file',
            'file' => [
                'nullable', 'required_without:file_url', 'file',
                $type === 'video' ? 'mimes:'.self::VIDEO_MIMES : 'mimes:'.self::DOC_MIMES,
                'max:'.($type === 'video' ? 1048576 : 51200), // KB: video 1GB, tài liệu 50MB (còn tùy php.ini)
            ],
        ]);

        $attrs = [
            'type' => $data['type'],
            'title' => $data['title'] ?? null,
            'downloadable' => $data['type'] === 'document',
        ];

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $attrs += [
                'file_path' => $file->store("courses/{$course->id}", 'local'),
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
            ];
        } else {
            $attrs['file_url'] = $data['file_url'];
        }

        try {
            $material = $course->materials()->create($attrs);
        } catch (\Throwable $e) {
            // Không để lại file mồ côi nếu ghi DB thất bại.
            if (isset($attrs['file_path'])) {
                Storage::disk('local')->delete($attrs['file_path']);
            }
            throw $e;
        }

        return response()->json($material, 201);
    }

    public function destroy(Request $request, Course $course, CourseMaterial $material)
    {
        abort_if($course->teacher->user_id !== $request->user()->id, 403, 'Không phải khóa học của bạn');
        abort_if($material->course_id !== $course->id, 404);

        // Xóa bản ghi trước, file sau: nếu xóa DB lỗi thì file vẫn còn nguyên (trước đây ngược lại -> bản ghi trỏ tới file đã mất).
        $path = $material->file_path;
        $material->delete();
        if ($path) {
            Storage::disk('local')->delete($path);
        }

        return response()->json(['message' => 'Đã xóa tài liệu']);
    }

    // Gia sư xem lại tài liệu của chính khóa mình (kèm link truy cập tạm thời)
    public function indexForTeacher(Request $request, Course $course)
    {
        abort_if($course->teacher->user_id !== $request->user()->id, 403, 'Không phải khóa học của bạn');

        return response()->json($this->present($course->materials, $request->user()));
    }

    // FR-13: học sinh xem tài liệu của khóa đã ghi danh, trong thời hạn truy cập
    public function indexForStudent(Request $request, Enrollment $enrollment)
    {
        abort_if($enrollment->student_id !== $request->user()->id, 403);

        if (! $enrollment->canViewMaterials()) {
            $expired = $enrollment->status === 'abandoned';

            return response()->json([
                'message' => $expired ? 'Đã hết hạn truy cập tài liệu (thời gian ân hạn sau khi khóa nghỉ ngang)' : 'Bạn chưa có quyền truy cập tài liệu của khóa học này',
            ], 403);
        }

        return response()->json($this->present($enrollment->course->materials, $request->user(), $enrollment->material_access_expires_at));
    }

    // Endpoint phát/tải file – bảo vệ bằng chữ ký URL (do server cấp) + kiểm tra lại quyền
    public function file(Request $request, CourseMaterial $material)
    {
        $user = User::find($request->query('u'));
        abort_if(! $user || ! $user->isActive() || ! $this->canAccess($user, $material), 403, 'Không có quyền truy cập tài liệu');
        abort_if(! $material->file_path || ! Storage::disk('local')->exists($material->file_path), 404);

        $path = Storage::disk('local')->path($material->file_path);
        $name = $material->original_name ?? basename($material->file_path);
        $headers = [
            'Content-Type' => $material->mime_type ?? 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        // Video: inline (hỗ trợ Range để tua) – tuyệt đối không attachment. Tài liệu: tải xuống.
        if ($material->isVideo()) {
            return response()->file($path, $headers + ['Content-Disposition' => 'inline']);
        }

        return response()->download($path, $name, $headers);
    }

    protected function canAccess(User $user, CourseMaterial $material): bool
    {
        if ($material->course->teacher->user_id === $user->id) {
            return true;
        }

        $enrollment = Enrollment::where('course_id', $material->course_id)
            ->where('student_id', $user->id)
            ->whereIn('status', Enrollment::MATERIAL_STATUSES)
            ->latest()
            ->first();

        return $enrollment?->canViewMaterials() ?? false;
    }

    protected function present($materials, User $user, $accessExpiresAt = null): array
    {
        return $materials->map(function (CourseMaterial $m) use ($user, $accessExpiresAt) {
            $item = $m->only(['id', 'type', 'title', 'original_name', 'mime_type', 'size', 'downloadable']);
            $item['url'] = $m->file_path
                ? URL::temporarySignedRoute('materials.file', now()->addMinutes(30), ['material' => $m->id, 'u' => $user->id])
                : $m->file_url;
            $item['created_at'] = $m->created_at?->toIso8601String();
            $item['access_expires_at'] = $accessExpiresAt;

            return $item;
        })->values()->all();
    }
}
