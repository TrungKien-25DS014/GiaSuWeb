<?php

namespace App\Services;

use App\Models\LiveSession;
use App\Models\TeacherLocation;
use Illuminate\Support\Collection;

/**
 * FR-6: truy vấn gia sư đang online trên bản đồ. Dùng chung cho:
 *  - trang Blade (HomeController / TeacherController@map) -> dữ liệu ban đầu `window.teacherLocations`
 *  - endpoint AJAX GET /api/teacher-locations (bộ lọc trực tiếp trên bản đồ)
 */
class TeacherMapService
{
    /**
     * Mỗi bản ghi trả về có thêm 2 thuộc tính tính toán:
     *  - is_live: gia sư đang livestream
     *  - is_online_now: đang online THẬT = (is_online + vị trí cập nhật trong N phút) hoặc đang livestream
     *
     * `include_offline` (mặc định tắt, và chỉ có tác dụng khi config giasu.map_show_offline = true):
     * trả thêm gia sư ngoại tuyến/vị trí đã cũ để bản đồ vẽ marker đỏ. Stats/online ids phải lọc theo is_online_now.
     *
     * @param  array{min_rating?:mixed, subject?:mixed, live_now?:mixed, lat?:mixed, lng?:mixed, radius_km?:mixed, include_offline?:mixed}  $filters
     * @return Collection<int, TeacherLocation>
     */
    public function locations(array $filters = []): Collection
    {
        $has = fn (string $k) => isset($filters[$k]) && $filters[$k] !== '' && $filters[$k] !== null;

        $liveTeacherIds = LiveSession::whereNull('ended_at')->whereNotNull('started_at')
            ->join('course_sessions', 'course_sessions.id', '=', 'live_sessions.course_session_id')
            ->join('courses', 'courses.id', '=', 'course_sessions.course_id')
            ->pluck('courses.teacher_id');

        $staleBefore = now()->subMinutes((int) config('giasu.location_stale_minutes'));
        $includeOffline = (bool) config('giasu.map_show_offline')
            && filter_var($filters['include_offline'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $query = TeacherLocation::query()
            ->with([
                'teacher.user',
                'teacher.courses' => fn ($q) => $q->where('status', 'published')
                    ->select('id', 'teacher_id', 'subject', 'num_live_sessions', 'max_students'),
            ])
            ->when(! $includeOffline, fn ($q) => $q->where('is_online', true)->where('updated_at', '>=', $staleBefore))
            ->whereHas('teacher', fn ($q) => $q->where('review_status', 'approved')
                ->when($has('min_rating'), fn ($t) => $t->where('rating_avg_month', '>=', (float) $filters['min_rating']))
                ->whereHas('user', fn ($u) => $u->where('status', 'active')));

        if ($has('subject')) {
            $subject = addcslashes((string) $filters['subject'], '%_\\');
            $query->whereHas('teacher.courses', fn ($q) => $q->where('status', 'published')->where('subject', 'like', "%{$subject}%"));
        }

        if (filter_var($filters['live_now'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->whereIn('teacher_id', $liveTeacherIds);
        }

        // Lọc theo bán kính: hộp giới hạn (bounding box) ở SQL + haversine chính xác ở PHP
        // (không dùng hàm toán học của DB để chạy giống nhau trên MySQL/MariaDB/SQLite).
        $center = null;
        if ($has('lat') && $has('lng') && $has('radius_km')) {
            $center = [(float) $filters['lat'], (float) $filters['lng'], (float) $filters['radius_km']];
            [$lat, $lng, $radius] = $center;
            $dLat = $radius / 111.32;
            $dLng = $radius / max(0.01, 111.32 * cos(deg2rad($lat)));
            $query->whereBetween('lat', [$lat - $dLat, $lat + $dLat])->whereBetween('lng', [$lng - $dLng, $lng + $dLng]);
        }

        $locations = $query->limit(1000)->get();

        if ($center) {
            $locations = $locations->filter(fn (TeacherLocation $l) => self::distanceKm($center[0], $center[1], $l->lat, $l->lng) <= $center[2]);
        }

        return $locations->take(500)->values()->each(function (TeacherLocation $l) use ($liveTeacherIds, $staleBefore) {
            $isLive = $liveTeacherIds->contains($l->teacher_id);
            $l->setAttribute('is_live', $isLive);
            $l->setAttribute('is_online_now', $isLive || ($l->is_online && $l->updated_at && $l->updated_at->gte($staleBefore)));
        });
    }

    /** Khoảng cách haversine (km) giữa 2 toạ độ. */
    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return 6371 * 2 * asin(min(1, sqrt($a)));
    }
}
