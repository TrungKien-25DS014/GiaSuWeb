<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Một đợt khóa tài khoản do Admin thực hiện. suspended_until = null nghĩa là khóa vĩnh viễn. */
class UserSuspension extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'source', 'reason', 'suspended_from', 'suspended_until', 'suspended_by', 'lifted_at', 'lifted_by'];

    protected $casts = [
        'suspended_from' => 'datetime',
        'suspended_until' => 'datetime',
        'lifted_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function admin()
    {
        return $this->belongsTo(User::class, 'suspended_by');
    }

    /** Đợt khóa còn hiệu lực: chưa mở và (vĩnh viễn hoặc chưa tới hạn). */
    public function scopeEffective(Builder $q): Builder
    {
        return $q->whereNull('lifted_at')
            ->where(fn ($w) => $w->whereNull('suspended_until')->orWhere('suspended_until', '>', now()));
    }

    public function isPermanent(): bool
    {
        return $this->suspended_until === null;
    }

    /** Dạng trả về cho giao diện admin (không lộ thêm thông tin riêng tư của admin). */
    public function toAdminArray(): array
    {
        return [
            'id' => $this->id,
            'reason' => $this->reason,
            'permanent' => $this->isPermanent(),
            'suspended_from' => $this->suspended_from?->toIso8601String(),
            'suspended_until' => $this->suspended_until?->toIso8601String(),
            'suspended_by_name' => $this->relationLoaded('admin') ? $this->admin?->full_name : null,
        ];
    }
}
