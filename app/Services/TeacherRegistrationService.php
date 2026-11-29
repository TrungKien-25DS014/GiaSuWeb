<?php

namespace App\Services;

use App\Models\TeacherDocument;
use App\Models\TeacherProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Lưu giấy tờ gia sư nộp lúc đăng ký (R3). Mọi file nằm ở disk "local" (storage/app/private, KHÔNG công khai),
 * cùng nơi và cùng cấu trúc với TeacherProfileController@uploadDocument => admin xem qua URL ký sẵn như cũ.
 */
class TeacherRegistrationService
{
    public const DISK = 'local';

    /**
     * Ghi file + tạo bản ghi teacher_documents. Ảnh CV -> type 'cv'; bằng cấp/chứng chỉ -> 'certificate' (tái dùng luồng
     * chứng chỉ hiện có: chờ duyệt, gợi ý OCR cho admin, chưa công khai).
     * Đường dẫn đã ghi được cộng dồn vào $stored để nơi gọi dọn file nếu giao dịch DB thất bại.
     *
     * @param  array<int, UploadedFile>  $credentials
     * @param  array<int, string>  $stored
     */
    public function storeDocuments(TeacherProfile $profile, UploadedFile $cv, array $credentials, array &$stored): void
    {
        $this->storeOne($profile, $cv, 'cv', $stored);
        foreach ($credentials as $file) {
            $this->storeOne($profile, $file, 'certificate', $stored);
        }
    }

    private function storeOne(TeacherProfile $profile, UploadedFile $file, string $type, array &$stored): void
    {
        $path = $file->store("teacher-documents/{$profile->id}", self::DISK);
        if (! $path) {
            throw new \RuntimeException('Không lưu được file giấy tờ.');
        }
        $stored[] = $path;

        $profile->documents()->create([
            'type' => $type,
            'original_name' => $file->getClientOriginalName(),
            'path' => $path,
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
            'review_status' => 'pending',
            'is_public' => false,
        ]);
    }

    /**
     * Gemini OCR cho ảnh bằng cấp/chứng chỉ: CHỈ chạy khi có GEMINI_API_KEY, chạy SAU khi đã trả response,
     * và mọi lỗi chỉ ghi log (không chặn đăng ký).
     */
    public function dispatchOcr(TeacherProfile $profile): void
    {
        if (! config('services.gemini.api_key')) {
            return;
        }

        foreach ($profile->documents()->where('type', 'certificate')->pluck('id') as $docId) {
            dispatch(function () use ($docId) {
                try {
                    $doc = TeacherDocument::find($docId);
                    if (! $doc) {
                        return;
                    }
                    $ocr = app(GeminiOcrService::class)->extractCertificateInfo(Storage::disk(self::DISK)->path($doc->path), (string) $doc->mime_type);
                    if ($ocr) {
                        $doc->update(['ocr_text' => $ocr]);
                    }
                } catch (Throwable $e) {
                    Log::warning('OCR giấy tờ đăng ký thất bại: '.get_class($e), ['document_id' => $docId]);
                }
            })->afterResponse();
        }
    }
}
