<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PostAttachment extends Model
{
    use HasUuids;

    protected $fillable = ['post_id', 'path', 'original_name', 'mime_type', 'size'];

    protected $hidden = ['path'];

    protected $appends = ['url', 'is_image'];

    public function post()
    {
        return $this->belongsTo(Post::class);
    }

    public function getUrlAttribute(): string
    {
        return route('community.attachments.file', $this);
    }

    public function getIsImageAttribute(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }
}
