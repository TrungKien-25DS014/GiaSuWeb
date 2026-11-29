<?php

namespace App\Services;

use App\Models\Course;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Truy vấn "danh sách gia sư" công khai: trang /tutors (có tìm kiếm, lọc, phân trang) và các khối rút gọn
 * ở trang chủ gia sư (gia sư nổi bật, danh sách gia sư).
 *
 * Quy tắc công khai giống phần còn lại của site (PublicContentService, TeacherMapService): chỉ hồ sơ ĐÃ DUYỆT
 * và tài khoản đang active. Chỉ lấy full_name + avatar_url của user (email/SĐT/năm sinh không bao giờ được nạp).
 */
class TutorDirectoryService
{
    /** Số gia sư tối đa mỗi trang của /tutors (yêu cầu nghiệp vụ). */
    public const PER_PAGE = 30;

    /** Các mức điểm sao tối thiểu cho bộ lọc đánh giá. */
    public const MIN_RATINGS = [3.0, 4.0, 4.5];

    /** Cách sắp xếp hợp lệ (khóa => nhãn hiển thị). */
    public const SORTS = [
        'rating' => 'Đánh giá cao nhất',
        'newest' => 'Mới tham gia',
        'name' => 'Tên A–Z',
    ];

    /**
     * Chuẩn hóa tham số lọc từ query string: giá trị lạ bị bỏ qua (không lỗi 422 cho một trang GET).
     *
     * @return array{q:string, subject:string, min_rating:?float, sort:string}
     */
    public function sanitizeFilters(array $input): array
    {
        $q = trim(preg_replace('/\s+/u', ' ', (string) ($input['q'] ?? '')));
        $subject = trim((string) ($input['subject'] ?? ''));
        $min = isset($input['min_rating']) && is_numeric($input['min_rating']) ? (float) $input['min_rating'] : null;
        $sort = (string) ($input['sort'] ?? '');

        return [
            'q' => mb_substr($q, 0, 100),
            'subject' => mb_substr($subject, 0, 100),
            'min_rating' => in_array($min, self::MIN_RATINGS, true) ? $min : null,
            'sort' => array_key_exists($sort, self::SORTS) ? $sort : 'rating',
        ];
    }

    /** Gia sư công khai kèm đủ dữ liệu cho card (tránh N+1: user, vị trí, môn của khóa published, số đánh giá). */
    public function publicQuery(): Builder
    {
        return TeacherProfile::query()
            ->with([
                'user:id,full_name,avatar_url',
                'location',
                'courses' => fn ($q) => $q->where('status', 'published')->select('id', 'teacher_id', 'subject'),
            ])
            ->withCount([
                'ratings',
                'courses as published_courses_count' => fn ($q) => $q->where('status', 'published'),
            ])
            ->where('review_status', 'approved')
            ->whereHas('user', fn ($u) => $u->where('status', 'active'));
    }

    /** Trang /tutors: tìm theo tên, lọc môn + điểm sao, sắp xếp, phân trang phía máy chủ. */
    public function paginate(array $filters, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        $query = $this->publicQuery();

        if ($filters['q'] !== '') {
            $like = '%'.addcslashes($filters['q'], '%_\\').'%';
            $query->whereHas('user', fn ($u) => $u->where('full_name', 'like', $like));
        }

        if ($filters['subject'] !== '') {
            $like = '%'.addcslashes($filters['subject'], '%_\\').'%';
            // "Môn dạy" của gia sư = môn khai trong hồ sơ HOẶC môn của khóa học đang mở.
            $query->where(fn ($w) => $w
                ->where('teacher_profiles.subjects', 'like', $like)
                ->orWhereHas('courses', fn ($c) => $c->where('status', 'published')->where('subject', 'like', $like)));
        }

        if ($filters['min_rating'] !== null) {
            // rating_avg_month mặc định là 5 khi chưa ai chấm => chỉ tính gia sư đã có ít nhất 1 lượt đánh giá thật.
            $query->whereHas('ratings')->where('teacher_profiles.rating_avg_month', '>=', $filters['min_rating']);
        }

        $this->applySort($query, $filters['sort']);

        // Chỉ nối vào liên kết phân trang những bộ lọc thật sự khác mặc định (URL gọn, không có sort=rating thừa).
        $keep = array_filter($filters, fn ($v, $k) => $v !== '' && $v !== null && ! ($k === 'sort' && $v === 'rating'), ARRAY_FILTER_USE_BOTH);

        return $query->paginate($perPage)->appends($keep);
    }

    /**
     * Gia sư nổi bật. Tiêu chí (hệ thống chỉ có điểm sao TRUNG BÌNH THÁNG, chưa có xếp hạng theo tuần):
     * có ít nhất 1 lượt đánh giá trong tháng hiện tại -> điểm sao TB tháng cao hơn xếp trên -> nhiều lượt đánh giá
     * trong tháng hơn xếp trên. Gia sư chưa được ai chấm không thể "nổi bật" (tránh điểm mặc định 5 sao).
     */
    public function featured(?string $excludeTeacherId, int $limit = 4): Collection
    {
        $month = now()->format('Y-m');

        return $this->publicQuery()
            ->withCount(['ratings as month_ratings_count' => fn ($q) => $q->where('month_key', $month)])
            ->whereHas('ratings', fn ($q) => $q->where('month_key', $month))
            ->when($excludeTeacherId, fn ($q) => $q->where('teacher_profiles.id', '!=', $excludeTeacherId))
            ->orderByDesc('teacher_profiles.rating_avg_month')
            ->orderByDesc('month_ratings_count')
            ->orderBy('teacher_profiles.id')
            ->limit($limit)
            ->get();
    }

    /** Danh sách rút gọn ở trang chủ: cùng thứ tự mặc định với /tutors, bỏ gia sư đang đăng nhập và các gia sư đã ở khối nổi bật. */
    public function preview(array $excludeTeacherIds, int $limit = 8): Collection
    {
        $query = $this->publicQuery();
        $exclude = array_values(array_filter($excludeTeacherIds));
        if ($exclude !== []) {
            $query->whereNotIn('teacher_profiles.id', $exclude);
        }
        $this->applySort($query, 'rating');

        return $query->limit($limit)->get();
    }

    /**
     * Các môn để lọc: lấy từ dữ liệu thật (môn của khóa đang mở + môn khai trong hồ sơ gia sư công khai),
     * không hard-code danh sách.
     *
     * @return array<int,string>
     */
    public function subjectOptions(): array
    {
        $fromCourses = Course::query()
            ->where('status', 'published')
            ->whereHas('teacher', fn ($t) => $t->where('review_status', 'approved')
                ->whereHas('user', fn ($u) => $u->where('status', 'active')))
            ->distinct()->pluck('subject');

        $fromProfiles = TeacherProfile::query()
            ->where('review_status', 'approved')
            ->whereNotNull('subjects')->where('subjects', '!=', '')
            ->whereHas('user', fn ($u) => $u->where('status', 'active'))
            ->distinct()->pluck('subjects')
            ->flatMap(fn ($s) => preg_split('/\s*[,;]\s*/u', (string) $s));

        // Gộp không phân biệt hoa/thường, giữ cách viết xuất hiện đầu tiên, sắp theo bảng chữ cái.
        return $fromCourses->concat($fromProfiles)
            ->map(fn ($s) => trim((string) $s))
            ->filter(fn ($s) => $s !== '')
            ->unique(fn ($s) => mb_strtolower($s))
            ->sort(fn ($a, $b) => strcoll($a, $b))
            ->values()
            ->all();
    }

    /** Môn dạy hiển thị trên card/khung chi tiết: môn khai trong hồ sơ + môn các khóa đang mở (không trùng). */
    public static function subjectsOf(TeacherProfile $teacher): array
    {
        $list = collect(preg_split('/\s*[,;]\s*/u', (string) $teacher->subjects))
            ->concat($teacher->relationLoaded('courses') ? $teacher->courses->pluck('subject') : [])
            ->map(fn ($s) => trim((string) $s))
            ->filter(fn ($s) => $s !== '')
            ->unique(fn ($s) => mb_strtolower($s))
            ->values();

        return $list->all();
    }

    /**
     * Vị trí hợp lệ để vẽ bản đồ nhỏ, hoặc null. Giữ đúng quy tắc riêng tư của bản đồ trang chủ
     * (TeacherMapService): gia sư ngoại tuyến chỉ lộ vị trí cuối khi config giasu.map_show_offline bật.
     *
     * @return array{lat:float,lng:float}|null
     */
    public static function publicLocation(TeacherProfile $teacher): ?array
    {
        $loc = $teacher->relationLoaded('location') ? $teacher->location : $teacher->location()->first();
        if (! $loc) {
            return null;
        }

        $lat = (float) $loc->lat;
        $lng = (float) $loc->lng;
        $valid = $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180 && ! ($lat == 0.0 && $lng == 0.0);
        if (! $valid) {
            return null;
        }

        $fresh = $loc->is_online && $loc->updated_at
            && $loc->updated_at->gte(now()->subMinutes((int) config('giasu.location_stale_minutes')));
        if (! $fresh && ! config('giasu.map_show_offline')) {
            return null;
        }

        return ['lat' => round($lat, 5), 'lng' => round($lng, 5)];
    }

    /** Đang online thật: có vị trí cập nhật trong N phút gần đây và bật is_online (cùng quy tắc với bản đồ). */
    public static function isOnline(TeacherProfile $teacher): bool
    {
        $loc = $teacher->relationLoaded('location') ? $teacher->location : $teacher->location()->first();

        return (bool) ($loc && $loc->is_online && $loc->updated_at
            && $loc->updated_at->gte(now()->subMinutes((int) config('giasu.location_stale_minutes'))));
    }

    /** Điểm sao hiển thị cho card, hoặc null khi gia sư chưa có đánh giá nào. */
    public static function displayRating(TeacherProfile $teacher): ?float
    {
        return ($teacher->ratings_count ?? 0) > 0 && $teacher->rating_avg_month > 0
            ? round((float) $teacher->rating_avg_month, 1)
            : null;
    }

    private function applySort(Builder $query, string $sort): void
    {
        match ($sort) {
            'newest' => $query->orderByDesc('teacher_profiles.created_at'),
            'name' => $query->orderBy(User::query()->select('full_name')->whereColumn('users.id', 'teacher_profiles.user_id')),
            // Gia sư đã có đánh giá lên trước (điểm cao -> thấp, nhiều lượt hơn trước), chưa có đánh giá xếp sau theo độ mới.
            default => $query
                ->orderByRaw('EXISTS (SELECT 1 FROM teacher_ratings tr WHERE tr.teacher_id = teacher_profiles.id) DESC')
                ->orderByDesc('teacher_profiles.rating_avg_month')
                ->orderByDesc('ratings_count')
                ->orderByDesc('teacher_profiles.created_at'),
        };

        // Khóa phụ cố định để phân trang không bị lặp/thiếu bản ghi khi các giá trị trên trùng nhau.
        $query->orderBy('teacher_profiles.id');
    }
}
