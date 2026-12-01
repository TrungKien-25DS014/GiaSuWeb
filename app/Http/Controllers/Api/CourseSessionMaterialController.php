<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CourseSession;
use App\Models\CourseSessionMaterial;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CourseSessionMaterialController extends Controller
{
    private const MAX_SIZE_KB = 20480;

    private const ALLOWED_MIME_TYPES = [
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/x-ole-storage'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/x-zip'],
        'ppt' => ['application/vnd.ms-powerpoint', 'application/x-ole-storage'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/x-zip'],
        'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/x-zip'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'zip' => ['application/zip', 'application/x-zip-compressed', 'application/x-zip'],
    ];

    public function index(Request $request, CourseSession $session)
    {
        $this->authorizeSessionAccess($request->user(), $session);

        return response()->json($session->materials()
            ->orderBy('created_at')
            ->get()
            ->map(fn (CourseSessionMaterial $material) => $this->present($material))
            ->values());
    }

    public function store(Request $request, CourseSession $session)
    {
        $this->authorizeTeacher($request->user(), $session);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.self::MAX_SIZE_KB],
        ], [
            'file.required' => 'Vui lòng chọn tệp tài liệu.',
            'file.file' => 'Tệp tải lên không hợp lệ.',
            'file.max' => 'Tệp vượt quá giới hạn 20 MB.',
        ]);
        /** @var UploadedFile $file */
        $file = $data['file'];
        $extension = strtolower($file->getClientOriginalExtension());
        $mimeType = $file->getMimeType();

        if (! isset(self::ALLOWED_MIME_TYPES[$extension])
            || ! $mimeType
            || ! in_array($mimeType, self::ALLOWED_MIME_TYPES[$extension], true)) {
            throw ValidationException::withMessages([
                'file' => 'Loại tệp không hợp lệ. Hãy chọn PDF, Word, PowerPoint, Excel, PNG, JPG hoặc ZIP.',
            ]);
        }

        $originalName = $this->safeOriginalName($file->getClientOriginalName());
        $storedName = Str::uuid().'.'.$extension;
        $directory = "session-materials/{$session->id}";
        $path = $file->storeAs($directory, $storedName, 'local');
        if (! $path) {
            throw new RuntimeException('Không lưu được tệp tài liệu.');
        }

        try {
            $material = $session->materials()->create([
                'original_name' => $originalName,
                'stored_name' => $storedName,
                'size_bytes' => $file->getSize(),
                'mime_type' => $mimeType,
                'uploaded_by' => $request->user()->id,
            ]);
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }

        return response()->json($this->present($material), 201);
    }

    public function destroy(Request $request, CourseSession $session, CourseSessionMaterial $material)
    {
        $this->authorizeTeacher($request->user(), $session);
        abort_if($material->session_id !== $session->id, 404);

        $path = $this->storagePath($material);
        $name = $material->original_name;
        $material->delete();
        if (Storage::disk('local')->exists($path) && ! Storage::disk('local')->delete($path)) {
            throw new RuntimeException('Đã xóa thông tin tài liệu nhưng không xóa được tệp lưu trữ.');
        }

        return response()->json(['message' => 'Đã xóa tài liệu', 'original_name' => $name]);
    }

    public function download(Request $request, CourseSessionMaterial $material)
    {
        $material->loadMissing('session.course.teacher');
        $this->authorizeSessionAccess($request->user(), $material->session);
        $path = $this->storagePath($material);
        abort_if(! Storage::disk('local')->exists($path), 404, 'Không tìm thấy tệp tài liệu');

        return response()->download(Storage::disk('local')->path($path), $material->original_name, [
            'Content-Type' => $material->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorizeSessionAccess(User $user, CourseSession $session): void
    {
        $session->loadMissing('course.teacher');
        if ($user->role === 'teacher') {
            $this->authorizeTeacher($user, $session);

            return;
        }

        $enrollment = $user->role === 'student' ? Enrollment::query()
            ->where('course_id', $session->course_id)
            ->where('student_id', $user->id)
            ->whereIn('status', Enrollment::MATERIAL_STATUSES)
            ->latest()
            ->first() : null;
        $allowed = $enrollment?->canViewMaterials() ?? false;
        abort_if(! $allowed, 403, 'Bạn chưa được xác nhận vào khóa học này');
    }

    private function authorizeTeacher(User $user, CourseSession $session): void
    {
        $session->loadMissing('course.teacher');
        abort_if(
            $user->role !== 'teacher' || $session->course?->teacher?->user_id !== $user->id,
            403,
            'Không phải gia sư sở hữu khóa học này'
        );
    }

    private function safeOriginalName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = trim($name, " .\t\n\r\0\x0B");
        $name = mb_substr($name, 0, 255, 'UTF-8');

        return $name !== '' ? $name : 'tai-lieu';
    }

    private function storagePath(CourseSessionMaterial $material): string
    {
        return "session-materials/{$material->session_id}/{$material->stored_name}";
    }

    private function present(CourseSessionMaterial $material): array
    {
        return [
            'id' => $material->id,
            'original_name' => $material->original_name,
            'size_bytes' => $material->size_bytes,
            'mime_type' => $material->mime_type,
            'created_at' => $material->created_at?->toIso8601String(),
            'download_url' => route('course-session-materials.download', ['material' => $material->id]),
        ];
    }
}
