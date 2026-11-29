<?php

namespace App\Support;

use Throwable;

/**
 * Bảo đảm có liên kết public/storage -> storage/app/public (tương đương `php artisan storage:link`).
 *
 * Vì sao cần: ảnh banner / ảnh bìa khóa học nằm ở disk "public" (storage/app/public) và được gọi qua URL /storage/...
 * Nếu public/storage chưa tồn tại (zip không chứa symlink, copy sang máy khác, clone mới) thì mọi ảnh đều không tải được.
 *
 * Trả về: 'exists' (đã có) | 'created' (vừa tạo) | 'repaired' (liên kết hỏng, đã tạo lại) | 'failed'.
 * Không bao giờ ném lỗi: thất bại chỉ trả 'failed' để không làm sập request.
 */
class PublicStorageLink
{
    public static function ensure(?string $link = null, ?string $target = null): string
    {
        $link ??= public_path('storage');
        $target ??= storage_path('app/public');

        try {
            $broken = is_link($link) && ! file_exists($link); // liên kết trỏ tới đường dẫn của máy khác / đã bị xóa
            if (! $broken && (is_link($link) || file_exists($link))) {
                return 'exists';
            }

            if (! is_dir($target)) {
                @mkdir($target, 0755, true);
            }

            if ($broken) {
                // Chỉ gỡ chính liên kết (không đụng nội dung đích). Windows: junction gỡ bằng rmdir.
                if (! @unlink($link)) {
                    @rmdir($link);
                }
            }

            app('files')->link($target, $link);

            if (is_link($link) || file_exists($link)) {
                return $broken ? 'repaired' : 'created';
            }
        } catch (Throwable $e) {
            // rơi xuống 'failed'
        }

        return 'failed';
    }
}
