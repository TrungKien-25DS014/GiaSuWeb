<?php

namespace App\Services;

use App\Models\SiteBanner;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Lưu / thay / gỡ ảnh banner. Validation file nằm ở controller; service chỉ thực hiện việc lưu an toàn.
 *  - Slot đơn (tutor_list, my_courses): replace() / remove() như trước.
 *  - Slot nhiều banner (home): add() / updateItem() / toggle() / move() / removeItem().
 */
class BannerService
{
    private const EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** Lưu file vào disk public với tên ngẫu nhiên; trả về [path, mime, [w, h]]. MIME lấy từ NỘI DUNG file. */
    private function storeFile(string $slot, UploadedFile $file): array
    {
        $mime = $file->getMimeType();
        $ext = self::EXTENSIONS[$mime] ?? null;
        if (! $ext) {
            throw new InvalidArgumentException('Định dạng ảnh không được hỗ trợ.');
        }

        $info = @getimagesize($file->getRealPath()) ?: [null, null];
        $path = $file->storeAs("banners/{$slot}", Str::uuid()->toString().'.'.$ext, SiteBanner::DISK);
        if (! $path) {
            throw new RuntimeException('Không lưu được file ảnh.');
        }

        return [$path, $mime, [$info[0], $info[1]]];
    }

    private function fileColumns(string $path, string $mime, array $size, UploadedFile $file): array
    {
        return [
            'image_path' => $path,
            'original_name' => Str::limit($file->getClientOriginalName(), 200, ''),
            'mime_type' => $mime,
            'size' => (int) $file->getSize(),
            'width' => $size[0],
            'height' => $size[1],
        ];
    }

    public function replace(string $slot, UploadedFile $file, User $by): SiteBanner
    {
        if (! array_key_exists($slot, SiteBanner::SLOTS) || SiteBanner::isMultiple($slot)) {
            throw new InvalidArgumentException('Vị trí banner không hợp lệ.');
        }

        [$path, $mime, $size] = $this->storeFile($slot, $file);
        $oldPath = SiteBanner::where('slot', $slot)->value('image_path');

        try {
            $banner = DB::transaction(fn () => SiteBanner::updateOrCreate(['slot' => $slot],
                $this->fileColumns($path, $mime, $size, $file) + ['updated_by' => $by->id]));
        } catch (Throwable $e) {
            Storage::disk(SiteBanner::DISK)->delete($path); // không để lại file mồ côi
            throw $e;
        }

        if ($oldPath && $oldPath !== $path) {
            $this->deleteFileIfUnused($oldPath);
        }

        return $banner;
    }

    public function remove(string $slot): bool
    {
        $banner = SiteBanner::where('slot', $slot)->first();
        if (! $banner) {
            return false;
        }

        $path = $banner->image_path;
        $banner->delete();
        $this->deleteFileIfUnused($path);

        return true;
    }

    // ------------------------------------------------------------------ Slot nhiều banner

    /** @param array{title?:?string,link_url?:?string,is_active?:bool} $attrs */
    public function add(string $slot, UploadedFile $file, User $by, array $attrs = []): SiteBanner
    {
        if (! SiteBanner::isMultiple($slot)) {
            throw new InvalidArgumentException('Vị trí này chỉ có 1 banner.');
        }
        if (SiteBanner::where('slot', $slot)->count() >= SiteBanner::MAX_PER_MULTI_SLOT) {
            throw new InvalidArgumentException('Tối đa '.SiteBanner::MAX_PER_MULTI_SLOT.' banner ở vị trí này. Hãy xóa bớt trước khi thêm.');
        }

        [$path, $mime, $size] = $this->storeFile($slot, $file);

        try {
            return DB::transaction(fn () => SiteBanner::create($this->fileColumns($path, $mime, $size, $file) + [
                'slot' => $slot,
                'title' => $attrs['title'] ?? null,
                'link_url' => $attrs['link_url'] ?? null,
                'is_active' => $attrs['is_active'] ?? true,
                'sort_order' => ((int) SiteBanner::where('slot', $slot)->max('sort_order')) + 1,
                'updated_by' => $by->id,
            ]));
        } catch (Throwable $e) {
            Storage::disk(SiteBanner::DISK)->delete($path);
            throw $e;
        }
    }

    /** Sửa tiêu đề/link/bật-tắt và (tùy chọn) thay ảnh. */
    public function updateItem(SiteBanner $banner, array $attrs, ?UploadedFile $file, User $by): SiteBanner
    {
        $oldPath = $banner->image_path;
        $cols = array_intersect_key($attrs, array_flip(['title', 'link_url', 'is_active'])) + ['updated_by' => $by->id];
        $newPath = null;

        if ($file) {
            [$newPath, $mime, $size] = $this->storeFile($banner->slot, $file);
            $cols += $this->fileColumns($newPath, $mime, $size, $file);
        }

        try {
            DB::transaction(fn () => $banner->update($cols));
        } catch (Throwable $e) {
            if ($newPath) {
                Storage::disk(SiteBanner::DISK)->delete($newPath);
            }
            throw $e;
        }

        if ($newPath && $oldPath !== $newPath) {
            $this->deleteFileIfUnused($oldPath);
        }

        return $banner->fresh();
    }

    public function toggle(SiteBanner $banner, User $by): SiteBanner
    {
        $banner->update(['is_active' => ! $banner->is_active, 'updated_by' => $by->id]);

        return $banner;
    }

    /** Đổi chỗ với banner liền kề cùng slot. $direction: up|down. Chuẩn hóa lại sort_order 1..n để không bị trùng. */
    public function move(SiteBanner $banner, string $direction): void
    {
        DB::transaction(function () use ($banner, $direction) {
            $ids = SiteBanner::where('slot', $banner->slot)->orderBy('sort_order')->orderBy('id')->lockForUpdate()->pluck('id')->all();
            $i = array_search($banner->id, $ids, true);
            $j = $direction === 'up' ? $i - 1 : $i + 1;

            if ($i !== false && isset($ids[$j])) {
                [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            }
            foreach ($ids as $pos => $id) {
                SiteBanner::whereKey($id)->update(['sort_order' => $pos + 1]);
            }
        });
    }

    public function removeItem(SiteBanner $banner): void
    {
        $path = $banner->image_path;
        $banner->delete();
        $this->deleteFileIfUnused($path);
    }

    /** Chỉ xoá file khi KHÔNG còn bản ghi banner nào (ở bất kỳ vị trí nào) trỏ tới nó. */
    private function deleteFileIfUnused(string $path): void
    {
        if (SiteBanner::where('image_path', $path)->exists()) {
            return;
        }

        try {
            Storage::disk(SiteBanner::DISK)->delete($path);
        } catch (Throwable $e) {
            Log::warning('Không xoá được ảnh banner cũ: '.$path, ['error' => $e->getMessage()]);
        }
    }
}
