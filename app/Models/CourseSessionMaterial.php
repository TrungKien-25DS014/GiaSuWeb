<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CourseSessionMaterial extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = [
        'session_id', 'original_name', 'stored_name', 'size_bytes', 'mime_type', 'uploaded_by',
    ];

    protected $casts = [
        'size_bytes' => 'integer',
        'created_at' => 'datetime',
    ];

    public function session()
    {
        return $this->belongsTo(CourseSession::class, 'session_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
