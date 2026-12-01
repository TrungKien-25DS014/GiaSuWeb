<?php

namespace App\Http\Controllers;

use App\Models\SiteBanner;
use App\Services\BannerService;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Throwable;

/**
 * Admin quản lý banner. Route nằm trong nhóm middleware auth + active + role:admin (routes/web.php)
 * nên quyền được kiểm tra ở backend, không chỉ ẩn nút.
 *  - Slot đơn (tutor_list, my_courses): xem / thay ảnh / gỡ.
 *  - Slot nhiều banner (home): thêm / sửa / bật-tắt / sắp xếp / xóa.
 */
class AdminBannerController extends Controller
{
    public const MAX_KB = 5120;

    public function index()
    {
        return redirect()->to(route('admin.config').'#banners');
    }

    private function imageRules(bool $required): array
    {
        return [
            'image' => [
                $required ? 'required' : 'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp',
                'max:'.self::MAX_KB, 'dimensions:min_width=800,min_height=200,max_width=6000,max_height=4000',
            ],
        ];
    }

    private function imageMessages(): array
    {
        return [
            'image.required' => 'Vui lòng chọn một ảnh để tải lên.',
            'image.uploaded' => 'Tải ảnh lên thất bại. Ảnh có thể vượt giới hạn dung lượng của máy chủ.',
            'image.image' => 'Tệp được chọn không phải ảnh hợp lệ.',
            'image.mimes' => 'Chỉ chấp nhận ảnh JPG, JPEG, PNG hoặc WebP.',
            'image.mimetypes' => 'Chỉ chấp nhận ảnh JPG, JPEG, PNG hoặc WebP.',
            'image.max' => 'Ảnh quá lớn. Dung lượng tối đa là '.(self::MAX_KB / 1024).' MB.',
            'image.dimensions' => 'Kích thước ảnh phải từ 800×200 đến 6000×4000 điểm ảnh.',
            'link_url.url' => 'Liên kết phải là địa chỉ http(s) hợp lệ.',
        ];
    }

    private function metaRules(): array
    {
        return ['title' => 'nullable|string|max:150', 'link_url' => 'nullable|url:http,https|max:2048', 'is_active' => 'nullable|boolean'];
    }

    // ------------------------------------------------------------------ Slot đơn

    public function update(Request $request, BannerService $service, string $slot)
    {
        abort_unless(array_key_exists($slot, SiteBanner::SLOTS) && ! SiteBanner::isMultiple($slot), 404);

        // Mỗi vị trí có "error bag" riêng để lỗi hiện đúng khung của nó.
        $request->validateWithBag($slot, $this->imageRules(true), $this->imageMessages());

        try {
            $service->replace($slot, $request->file('image'), $request->user());
        } catch (Throwable $e) {
            report($e);

            return $this->redirectToBannerSection('error', 'Không thể lưu banner. Vui lòng thử lại.');
        }

        return $this->redirectToBannerSection('success', 'Đã cập nhật banner "'.SiteBanner::SLOTS[$slot]['label'].'".');
    }

    public function destroy(BannerService $service, string $slot)
    {
        abort_unless(array_key_exists($slot, SiteBanner::SLOTS) && ! SiteBanner::isMultiple($slot), 404);

        $service->remove($slot);

        return $this->redirectToBannerSection('success', 'Đã gỡ banner "'.SiteBanner::SLOTS[$slot]['label'].'". Trang sẽ dùng nền mặc định.');
    }

    // ------------------------------------------------------------------ Slot nhiều banner (home)

    public function store(Request $request, BannerService $service, string $slot)
    {
        abort_unless(SiteBanner::isMultiple($slot), 404);

        $request->validateWithBag('new-'.$slot, $this->imageRules(true) + $this->metaRules(), $this->imageMessages());

        try {
            $service->add($slot, $request->file('image'), $request->user(), [
                'title' => $request->input('title'),
                'link_url' => $request->input('link_url'),
                'is_active' => $request->boolean('is_active', true),
            ]);
        } catch (InvalidArgumentException $e) {
            return $this->redirectToBannerSection('error', $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return $this->redirectToBannerSection('error', 'Không thể lưu banner. Vui lòng thử lại.');
        }

        return $this->redirectToBannerSection('success', 'Đã thêm banner trang chủ.');
    }

    public function updateItem(Request $request, BannerService $service, SiteBanner $banner)
    {
        abort_unless(SiteBanner::isMultiple($banner->slot), 404);

        $request->validateWithBag('item-'.$banner->id, $this->imageRules(false) + $this->metaRules(), $this->imageMessages());

        try {
            $service->updateItem($banner, [
                'title' => $request->input('title'),
                'link_url' => $request->input('link_url'),
                'is_active' => $request->boolean('is_active'),
            ], $request->file('image'), $request->user());
        } catch (Throwable $e) {
            report($e);

            return $this->redirectToBannerSection('error', 'Không thể lưu banner. Vui lòng thử lại.');
        }

        return $this->redirectToBannerSection('success', 'Đã cập nhật banner.');
    }

    public function toggle(Request $request, BannerService $service, SiteBanner $banner)
    {
        abort_unless(SiteBanner::isMultiple($banner->slot), 404);
        $b = $service->toggle($banner, $request->user());

        return $this->redirectToBannerSection('success', $b->is_active ? 'Đã bật hiển thị banner.' : 'Đã tắt hiển thị banner.');
    }

    public function move(Request $request, BannerService $service, SiteBanner $banner)
    {
        abort_unless(SiteBanner::isMultiple($banner->slot), 404);
        $data = $request->validate(['direction' => 'required|in:up,down']);
        $service->move($banner, $data['direction']);

        return $this->redirectToBannerSection('success', 'Đã đổi thứ tự banner.');
    }

    public function destroyItem(BannerService $service, SiteBanner $banner)
    {
        abort_unless(SiteBanner::isMultiple($banner->slot), 404);
        $service->removeItem($banner);

        return $this->redirectToBannerSection('success', 'Đã xóa banner.');
    }

    private function redirectToBannerSection(string $flashType, string $message)
    {
        return redirect()->to(route('admin.config').'#banners')->with($flashType, $message);
    }
}
