<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class TeacherRating extends Model
{
    use HasUuids;

    protected $fillable = ['teacher_id', 'enrollment_id', 'course_session_id', 'stars', 'comment', 'month_key'];

    protected $casts = ['stars' => 'integer'];

    public function teacher()
    {
        return $this->belongsTo(TeacherProfile::class, 'teacher_id');
    }

    public function enrollment()
    {
        return $this->belongsTo(Enrollment::class);
    }
}
