<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class LiveSession extends Model
{
    use HasUuids;

    protected $fillable = ['course_session_id', 'room_id', 'started_at', 'ended_at', 'recording_url', 'egress_id'];

    protected $casts = ['started_at' => 'datetime', 'ended_at' => 'datetime'];

    public function courseSession()
    {
        return $this->belongsTo(CourseSession::class);
    }

    public function isOpen(): bool
    {
        return $this->started_at !== null && $this->ended_at === null;
    }
}
