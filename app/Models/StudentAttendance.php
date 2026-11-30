<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class StudentAttendance extends Model
{
    use HasUuids;

    protected $fillable = ['student_id', 'checked_in_on'];

    protected $casts = ['checked_in_on' => 'date'];

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}
