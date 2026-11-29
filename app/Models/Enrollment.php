<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Enrollment extends Model
{
    use HasUuids;

    /**
     * Vòng đời đăng ký: pending_confirmation (chờ gia sư xác nhận) -> active (đang học) -> completed
     *                                          \-> rejected (gia sư từ chối / quá hạn)   \-> abandoned (nghỉ ngang)
     */

    /** Các trạng thái đang chiếm 1 chỗ trong khóa học. */
    public const SEAT_STATUSES = ['pending_confirmation', 'active'];

    /** Các trạng thái được xem tài liệu (abandoned còn phụ thuộc thời hạn ân hạn). */
    public const MATERIAL_STATUSES = ['active', 'completed', 'abandoned'];

    protected $fillable = [
        'course_id', 'student_id', 'status', 'material_access_expires_at',
        'missed_session_count', 'confirmed_at',
    ];

    protected $casts = [
        'material_access_expires_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'missed_session_count' => 'integer',
    ];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    /** Học sinh đã đăng ký, đang chờ gia sư xác nhận. */
    public function scopeAwaitingTeacher($query)
    {
        return $query->where('status', 'pending_confirmation');
    }

    public function ratings()
    {
        return $this->hasMany(TeacherRating::class);
    }

    public function canViewMaterials(): bool
    {
        if (! in_array($this->status, self::MATERIAL_STATUSES, true)) {
            return false;
        }
        if ($this->status === 'abandoned') {
            return $this->material_access_expires_at !== null && $this->material_access_expires_at->isFuture();
        }

        return true;
    }
}
