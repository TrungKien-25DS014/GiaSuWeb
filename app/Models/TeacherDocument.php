<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class TeacherDocument extends Model
{
    use HasUuids;

    protected $fillable = [
        'teacher_id', 'type', 'original_name', 'path', 'mime_type', 'size',
        'ocr_text', 'display_text', 'is_public', 'review_status',
    ];

    protected $hidden = ['path', 'ocr_text'];

    protected $casts = ['is_public' => 'boolean'];

    public function teacher()
    {
        return $this->belongsTo(TeacherProfile::class, 'teacher_id');
    }
}
