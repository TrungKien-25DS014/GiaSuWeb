<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CourseMaterial extends Model
{
    use HasUuids;

    protected $fillable = [
        'course_id', 'type', 'title', 'file_url', 'file_path',
        'original_name', 'mime_type', 'size', 'downloadable',
    ];

    // Đường dẫn nội bộ & link gốc không bao giờ lộ ra JSON; truy cập qua URL ký tạm thời.
    protected $hidden = ['file_path', 'file_url'];

    protected $casts = ['downloadable' => 'boolean', 'size' => 'integer'];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function isVideo(): bool
    {
        return $this->type === 'video';
    }
}
