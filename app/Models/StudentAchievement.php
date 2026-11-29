<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class StudentAchievement extends Model
{
    use HasUuids;

    /** Danh mục "Loại minh chứng" của form vinh danh trên web (giá trị lưu vào cột `level`). */
    public const EVIDENCE_TYPES = [
        'Giải thưởng / cuộc thi',
        'Chứng chỉ / bằng khen',
        'Kết quả học tập / điểm số',
        'Dự án / sản phẩm học tập',
        'Hoạt động cộng đồng',
        'Khác',
    ];

    protected $fillable = [
        'student_id', 'teacher_id', 'level', 'description', 'evidence_url', 'evidence_image_path', 'status', 'reviewed_at',
    ];

    protected $casts = ['reviewed_at' => 'datetime'];

    // Đường dẫn file là nội bộ: không bao giờ lộ ra JSON công khai. Chỉ lộ cờ has_evidence_image.
    protected $hidden = ['evidence_image_path'];

    protected $appends = ['has_evidence_image'];

    public function getHasEvidenceImageAttribute(): bool
    {
        return ! empty($this->attributes['evidence_image_path'] ?? null);
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function teacher()
    {
        return $this->belongsTo(TeacherProfile::class, 'teacher_id');
    }
}
