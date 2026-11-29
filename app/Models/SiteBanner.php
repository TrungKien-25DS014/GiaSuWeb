<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Banner trang do Admin quản lý. Mỗi vị trí (slot) một bản ghi, độc lập hoàn toàn với nhau.
 */
class SiteBanner extends Model
{
    public const SLOT_TUTOR_LIST = 'tutor_list';

    public const SLOT_MY_COURSES = 'my_courses';

    public const SLOT_HOME = 'home';

    public const SLOT_HOME_ROADMAP = 'home_roadmap';

    /** Số banner tối đa ở slot cho phép nhiều banner. */
    public const MAX_PER_MULTI_SLOT = 10;

    public const DISK = 'public';

    /** Khai báo các vị trí banner. Thêm vị trí mới chỉ cần thêm 1 dòng ở đây (không cần migration). */
    public const SLOTS = [
        self::SLOT_TUTOR_LIST => [
            'label' => 'Trang danh sách gia sư',
            'description' => 'Banner đầu trang /tutors (dành cho khách và học sinh).',
            'route' => 'tutors.index',
        ],
        self::SLOT_MY_COURSES => [
            'label' => 'Trang Khóa học của tôi',
            'description' => 'Banner đầu trang /student/courses (dành cho học sinh).',
            'route' => 'student.courses',
        ],
        self::SLOT_HOME => [
            'label' => 'Trang chủ',
            'description' => 'Dải banner (trượt tự động) ở trang chủ /. Có thể thêm nhiều banner, bật/tắt và sắp xếp thứ tự.',
            'route' => 'home',
            'multiple' => true,
        ],
        self::SLOT_HOME_ROADMAP => [
            'label' => 'Ảnh lộ trình trang chủ',
            'description' => 'Ảnh minh họa ở mục "Lộ trình được thiết kế riêng" trên trang chủ /.',
            'route' => 'home',
        ],
    ];

    public static function isMultiple(string $slot): bool
    {
        return (bool) (self::SLOTS[$slot]['multiple'] ?? false);
    }

    protected $fillable = [
        'slot', 'image_path', 'original_name', 'mime_type', 'size', 'width', 'height', 'updated_by',
        'title', 'link_url', 'is_active', 'sort_order',
    ];

    protected $casts = ['size' => 'integer', 'width' => 'integer', 'height' => 'integer', 'is_active' => 'boolean', 'sort_order' => 'integer'];

    public static function forSlot(string $slot): ?self
    {
        return static::where('slot', $slot)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->first();
    }

    /** Mọi banner (kể cả đang tắt) của 1 slot – dùng cho trang quản trị. */
    public static function allForSlot(string $slot)
    {
        return static::where('slot', $slot)->orderBy('sort_order')->orderBy('id')->get();
    }

    /** Banner ĐANG BẬT có file ảnh còn tồn tại của 1 slot, theo thứ tự hiển thị (trang chủ). Không bao giờ ném lỗi khi rỗng. */
    public static function activeForSlot(string $slot)
    {
        return static::where('slot', $slot)->where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn (self $b) => $b->url() !== null)->values();
    }

    /** URL công khai của ảnh (kèm ?v= để trình duyệt tải lại khi Admin thay ảnh). Null nếu chưa cấu hình / file đã mất. */
    public function url(): ?string
    {
        if (! $this->image_path || ! Storage::disk(self::DISK)->exists($this->image_path)) {
            return null;
        }

        return asset('storage/'.ltrim($this->image_path, '/')).'?v='.($this->updated_at?->timestamp ?? 0);
    }

    public static function urlFor(string $slot): ?string
    {
        return static::forSlot($slot)?->url();
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
