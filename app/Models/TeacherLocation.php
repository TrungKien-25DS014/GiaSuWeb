<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class TeacherLocation extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['teacher_id', 'lat', 'lng', 'is_online', 'updated_at'];

    protected $casts = [
        'lat' => 'float',
        'lng' => 'float',
        'is_online' => 'boolean',
        'updated_at' => 'datetime',
    ];

    public function teacher()
    {
        return $this->belongsTo(TeacherProfile::class, 'teacher_id');
    }
}
