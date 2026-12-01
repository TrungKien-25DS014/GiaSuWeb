<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TeacherProfile extends Model
{
    use HasFactory, HasUuids;

    public const PRIVATE_FIELDS = ['review_note'];

    protected $fillable = [
        'user_id', 'bio', 'experience', 'subjects', 'experience_years',
        'review_status', 'review_note', 'rating_avg_month', 'rating_total',
    ];

    // Ghi chú duyệt hồ sơ chỉ dành cho chính gia sư / admin: ẩn mặc định khỏi response công khai.
    protected $hidden = self::PRIVATE_FIELDS;

    protected $casts = ['rating_avg_month' => 'float', 'rating_total' => 'integer'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function locations()
    {
        return $this->hasMany(TeacherLocation::class, 'teacher_id');
    }

    public function location()
    {
        return $this->hasOne(TeacherLocation::class, 'teacher_id');
    }

    public function courses()
    {
        return $this->hasMany(Course::class, 'teacher_id');
    }

    public function ratings()
    {
        return $this->hasMany(TeacherRating::class, 'teacher_id');
    }

    public function suspensions()
    {
        return $this->hasMany(TeacherSuspension::class, 'teacher_id');
    }

    public function documents()
    {
        return $this->hasMany(TeacherDocument::class, 'teacher_id');
    }

    /** Đang online thật: có vị trí, is_online và vị trí còn "tươi" (cùng quy tắc với TeacherMapService). */
    public function isOnlineNow(): bool
    {
        $loc = $this->relationLoaded('location') ? $this->location : $this->location()->first();

        return (bool) ($loc && $loc->is_online && $loc->updated_at
            && $loc->updated_at->gte(now()->subMinutes((int) config('giasu.location_stale_minutes'))));
    }

    /**
     * Vị trí được phép công khai (cho bản đồ mini trong hồ sơ). Null nếu chưa có toạ độ thật, hoặc server tắt
     * hiển thị vị trí gia sư ngoại tuyến (giasu.map_show_offline = false) và gia sư đang không online.
     *
     * @return array{lat:float,lng:float,is_online:bool,updated_at:?string}|null
     */
    public function publicLocation(): ?array
    {
        $loc = $this->relationLoaded('location') ? $this->location : $this->location()->first();
        if (! $loc || $loc->lat === null || $loc->lng === null) {
            return null;
        }

        $online = $this->isOnlineNow();
        if (! $online && ! config('giasu.map_show_offline')) {
            return null;
        }

        return [
            'lat' => (float) $loc->lat,
            'lng' => (float) $loc->lng,
            'is_online' => $online,
            'updated_at' => $loc->updated_at?->toIso8601String(),
        ];
    }

    public function isApproved(): bool
    {
        return $this->review_status === 'approved';
    }

    /** Được phép tạo khóa học / dạy: hồ sơ đã được Admin duyệt và tài khoản không bị khóa. */
    public function canTeach(): bool
    {
        return $this->isApproved() && $this->user?->isActive();
    }
}
