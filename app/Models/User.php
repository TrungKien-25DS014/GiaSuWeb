<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasUuids, Notifiable;

    protected $fillable = [
        'full_name', 'birth_year', 'email', 'phone',
        'password_hash', 'avatar_url', 'role', 'status', 'last_seen_at',
    ];

    protected $casts = ['last_seen_at' => 'datetime'];

    /**
     * An toàn theo mặc định: thông tin liên hệ KHÔNG bao giờ lộ qua các endpoint công khai
     * (bài viết, khóa học, bản đồ...). Endpoint của chính chủ / admin gọi ->makeVisible(User::PRIVATE_FIELDS).
     */
    public const PRIVATE_FIELDS = ['email', 'phone', 'birth_year'];

    protected $hidden = ['password_hash', 'remember_token', 'email', 'phone', 'birth_year'];

    // Cột mật khẩu là password_hash (không phải "password" mặc định của Laravel)
    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }

    public function teacherProfile()
    {
        return $this->hasOne(TeacherProfile::class);
    }

    public function posts()
    {
        return $this->hasMany(Post::class, 'author_id');
    }

    public function achievements()
    {
        return $this->hasMany(StudentAchievement::class, 'student_id');
    }

    /**
     * Ghi đè quan hệ notifications() mặc định của trait Notifiable (bảng morph chuẩn Laravel)
     * bằng bảng notifications tự viết, dùng chung cho cả 3 role — xem NotificationService.
     */
    public function notifications()
    {
        return $this->hasMany(Notification::class)->latest();
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class, 'student_id');
    }

    public function attendances()
    {
        return $this->hasMany(StudentAttendance::class, 'student_id');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function teacherApprovalMessage(): ?string
    {
        if ($this->role !== 'teacher') {
            return null;
        }

        return match ($this->teacherProfile?->review_status) {
            'approved' => null,
            'rejected' => 'Hồ sơ gia sư đã bị từ chối. Vui lòng xem lý do trong email.',
            default => 'Hồ sơ gia sư đang chờ duyệt. Bạn có thể đăng nhập sau khi hồ sơ được duyệt.',
        };
    }

    /** Đang online: có hoạt động trong config('giasu.presence_minutes') phút gần nhất (không phải "đã đăng nhập"). */
    public function isOnline(): bool
    {
        return $this->last_seen_at !== null
            && $this->last_seen_at->gte(now()->subMinutes((int) config('giasu.presence_minutes', 5)));
    }

    public function scopeOnline($query)
    {
        return $query->where('last_seen_at', '>=', now()->subMinutes((int) config('giasu.presence_minutes', 5)));
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    /** Payload trả về cho chính chủ đăng nhập. */
    public function toOwnerArray(): array
    {
        $this->makeVisible(self::PRIVATE_FIELDS);
        $this->loadMissing('teacherProfile');
        $this->teacherProfile?->makeVisible(TeacherProfile::PRIVATE_FIELDS);

        return $this->toArray();
    }
}
