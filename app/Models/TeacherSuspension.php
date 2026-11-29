<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class TeacherSuspension extends Model
{
    use HasUuids;

    protected $fillable = ['teacher_id', 'month_key', 'avg_rating', 'suspended_from', 'suspended_until', 'lifted_at'];

    protected $casts = [
        'avg_rating' => 'float',
        'suspended_from' => 'datetime',
        'suspended_until' => 'datetime',
        'lifted_at' => 'datetime',
    ];

    public function teacher()
    {
        return $this->belongsTo(TeacherProfile::class, 'teacher_id');
    }
}
