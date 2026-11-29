<?php

namespace App\Services;

use App\Models\Course;
use App\Models\LiveSession;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * BUG-08: dọn file ghi hình (S3) của buổi live khi khóa học kết thúc.
 *
 * Nguyên tắc an toàn:
 *  - Gọi S3 NGOÀI mọi transaction DB do service này mở (service không mở transaction nào).
 *  - Chỉ xóa recording_url trong DB sau khi xác nhận file không còn trên S3. Disk s3 cấu hình `throw => false`
 *    nên delete() trả false khi lỗi -> phải kiểm tra lại bằng exists() chứ không đoán.
 *  - Cập nhật DB có so khớp URL cũ: nếu request khác đã ghi URL mới thì không xóa nhầm.
 *  - Không log URL (có thể kèm chữ ký) hay thông điệp ngoại lệ (có thể chứa key/secret) — chỉ log id, s3_key, tên lớp ngoại lệ.
 *  - Mọi lỗi được bắt và trả về kết quả (false / số còn lại) để không làm sập scheduler hoặc request đã commit.
 */
class LiveRecordingCleanupService
{
    protected const DISK = 's3';

    /** Xóa file ghi hình của 1 buổi live. true = file đã không còn và recording_url đã được xóa (hoặc không có gì để xóa). */
    public function purgeRecording(LiveSession $session): bool
    {
        $url = $session->recording_url;
        if (! is_string($url) || trim($url) === '') {
            return true; // không có recording -> coi như đã sạch
        }

        $key = $this->extractKey($url);
        if ($key === null) {
            // Không log $url: có thể chứa query chữ ký/thông tin nhạy cảm.
            Log::warning('Không suy ra được S3 key từ recording_url, giữ nguyên để kiểm tra thủ công.', [
                'live_session_id' => $session->getKey(),
            ]);

            return false;
        }

        if (! $this->deleteFromS3($session, $key)) {
            return false;
        }

        return $this->clearRecordingUrl($session, $url);
    }

    /** Xóa mọi recording của 1 khóa. Trả về số recording CÒN LẠI (chưa xóa được). */
    public function purgeForCourse(Course $course): int
    {
        $remaining = 0;

        try {
            $sessions = LiveSession::query()
                ->whereNotNull('recording_url')->where('recording_url', '!=', '')
                ->whereHas('courseSession', fn ($q) => $q->where('course_id', $course->getKey()))
                ->get();
        } catch (Throwable $e) {
            Log::error('Không truy vấn được recording cần dọn của khóa học.', [
                'course_id' => $course->getKey(), 'exception' => $e::class,
            ]);

            return 1; // không xác nhận được -> báo "còn lại" để người gọi biết chưa sạch
        }

        foreach ($sessions as $live) {
            if (! $this->purgeRecording($live)) {
                $remaining++;
            }
        }

        return $remaining;
    }

    /**
     * Thử lại cho các khóa ĐÃ ĐÓNG còn sót recording_url (lần xóa trước lỗi / app chết giữa chừng).
     *
     * @return array{attempted:int, remaining:int}
     */
    public function purgePending(int $limit): array
    {
        $limit = max(1, $limit);
        $attempted = 0;

        try {
            $pending = $this->pendingQuery()->orderBy('ended_at')->orderBy('id')->limit($limit)->get();
        } catch (Throwable $e) {
            Log::error('Không truy vấn được danh sách recording tồn đọng.', ['exception' => $e::class]);

            return ['attempted' => 0, 'remaining' => 0];
        }

        foreach ($pending as $live) {
            $attempted++;
            $this->purgeRecording($live);
        }

        try {
            $remaining = $this->pendingQuery()->count();
        } catch (Throwable $e) {
            Log::error('Không đếm được recording tồn đọng.', ['exception' => $e::class]);
            $remaining = 0;
        }

        return ['attempted' => $attempted, 'remaining' => $remaining];
    }

    /** Live session còn recording_url thuộc khóa đã đóng. */
    protected function pendingQuery()
    {
        return LiveSession::query()
            ->whereNotNull('recording_url')->where('recording_url', '!=', '')
            ->whereHas('courseSession.course', fn ($q) => $q->where('status', 'closed'));
    }

    /** Xóa object và xác nhận không còn. true = chắc chắn đã không còn trên S3. */
    protected function deleteFromS3(LiveSession $session, string $key): bool
    {
        $context = ['live_session_id' => $session->getKey(), 's3_key' => $key];

        try {
            $disk = Storage::disk(self::DISK); // resolve mỗi lần gọi (không giữ disk trong constructor)

            if ($disk->delete($key)) {
                return true;
            }

            // delete() = false: có thể do lỗi thật, hoặc driver báo false cho file không tồn tại -> kiểm tra lại.
            if (! $disk->exists($key)) {
                return true;
            }

            Log::error('Xóa recording trên S3 thất bại (file vẫn còn), giữ recording_url để thử lại.', $context);

            return false;
        } catch (Throwable $e) {
            // Không log $e->getMessage(): có thể chứa access key / secret.
            Log::error('Lỗi khi xóa recording trên S3, giữ recording_url để thử lại.', $context + ['exception' => $e::class]);

            return false;
        }
    }

    /** Xóa recording_url CHỈ KHI vẫn còn đúng URL cũ (tránh xóa nhầm URL mới do request khác ghi). */
    protected function clearRecordingUrl(LiveSession $session, string $oldUrl): bool
    {
        try {
            $cleared = LiveSession::whereKey($session->getKey())
                ->where('recording_url', $oldUrl)
                ->update(['recording_url' => null]);

            if ($cleared > 0) {
                $session->setAttribute('recording_url', null);
                $session->syncOriginalAttribute('recording_url');
            }

            return true; // file cũ đã xóa; nếu URL đã bị thay bằng URL mới thì giữ nguyên URL mới
        } catch (Throwable $e) {
            Log::error('Đã xóa file S3 nhưng không cập nhật được recording_url (lần chạy sau sẽ xử lý lại, idempotent).', [
                'live_session_id' => $session->getKey(), 'exception' => $e::class,
            ]);

            return false;
        }
    }

    /**
     * Suy ra object key từ giá trị recording_url. Hỗ trợ: key thuần, s3://bucket/key,
     * virtual-hosted (bucket.s3.region.amazonaws.com/key), path-style (s3.region.amazonaws.com/bucket/key),
     * endpoint tùy biến path-style (host/bucket/key), có mã hóa %xx. Trả null nếu không an toàn / không suy ra được.
     */
    protected function extractKey(string $value): ?string
    {
        $value = trim($value);

        // Không có scheme -> LiveKit trả "filename" = chính là key (giữ nguyên, không decode).
        if (! preg_match('#^[a-z][a-z0-9+.\-]*://#i', $value)) {
            return $this->safeKey(ltrim($value, '/'));
        }

        $parts = parse_url($value); // query/fragment (chữ ký) tự bị tách ra khỏi path
        if ($parts === false || empty($parts['host'])) {
            return null;
        }

        $host = strtolower($parts['host']);
        $scheme = strtolower($parts['scheme'] ?? '');
        $path = ltrim(rawurldecode($parts['path'] ?? ''), '/');
        $bucket = (string) config('filesystems.disks.s3.bucket');

        if ($scheme === 's3') {
            // s3://bucket/key -> host là bucket, path là key.
            return $this->safeKey($path);
        }

        $virtualHosted = $bucket !== '' && str_starts_with($host, strtolower($bucket).'.');

        if (! $virtualHosted) {
            // Path-style: phần đầu của path là tên bucket.
            $awsPathStyle = (bool) preg_match('/^s3([.-][a-z0-9-]+)?\.amazonaws\.com(\.cn)?$/', $host);

            if ($bucket !== '' && ($path === $bucket || str_starts_with($path, $bucket.'/'))) {
                $path = ltrim(substr($path, strlen($bucket)), '/');
            } elseif ($awsPathStyle) {
                $path = str_contains($path, '/') ? substr($path, strpos($path, '/') + 1) : '';
            }
        }

        return $this->safeKey($path);
    }

    protected function safeKey(string $key): ?string
    {
        if ($key === '' || str_contains($key, "\0") || in_array('..', explode('/', $key), true)) {
            return null;
        }

        return $key;
    }
}