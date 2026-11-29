<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Course extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'teacher_id', 'subject', 'description', 'thumbnail_url', 'num_live_sessions',
        'max_students', 'status', 'abandoned_at',
        'approval_status', 'submitted_at', 'reviewed_by', 'reviewed_at', 'rejection_reason',
    ];

    public const APPROVAL_NONE = 'none';

    public const APPROVAL_PENDING = 'pending';

    public const APPROVAL_APPROVED = 'approved';

    public const APPROVAL_REJECTED = 'rejected';

    /** Trạng thái hiển thị cho Admin/bộ lọc: draft | pending_approval | rejected | published | closed. */
    public const REVIEW_STATES = ['draft', 'pending_approval', 'rejected', 'published', 'closed'];

    protected $casts = [
        'num_live_sessions' => 'integer',
        'max_students' => 'integer',
        'abandoned_at' => 'datetime',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
    ];

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** Trạng thái tổng hợp (status + approval_status) cho giao diện quản trị. */
    public function reviewState(): string
    {
        if ($this->status === 'draft' && $this->approval_status === self::APPROVAL_PENDING) {
            return 'pending_approval';
        }
        if ($this->status === 'draft' && $this->approval_status === self::APPROVAL_REJECTED) {
            return 'rejected';
        }

        return $this->status;
    }

    /** @return array{0:string,1:string} [lớp badge, nhãn tiếng Việt] cho trạng thái tổng hợp. */
    public function reviewBadge(): array
    {
        return match ($this->reviewState()) {
            'published' => ['badge--success', 'Đang mở'],
            'pending_approval' => ['badge--warning', 'Chờ Admin duyệt'],
            'rejected' => ['badge--danger', 'Bị từ chối'],
            'closed' => ['badge--info', 'Đã đóng'],
            default => ['badge--info', 'Bản nháp'],
        };
    }

    /** Lọc theo trạng thái tổng hợp (xem reviewState()). Giá trị lạ -> không lọc. */
    public function scopeReviewState($query, ?string $state)
    {
        return match ($state) {
            'pending_approval' => $query->where('courses.status', 'draft')->where('courses.approval_status', self::APPROVAL_PENDING),
            'rejected' => $query->where('courses.status', 'draft')->where('courses.approval_status', self::APPROVAL_REJECTED),
            'draft' => $query->where('courses.status', 'draft')->whereNotIn('courses.approval_status', [self::APPROVAL_PENDING, self::APPROVAL_REJECTED]),
            'published', 'closed' => $query->where('courses.status', $state),
            default => $query,
        };
    }

    /**
     * Khóa học gia sư được thấy trong giao diện của mình: chỉ "Chờ Admin duyệt", "Đang mở" (và "Đã đóng" để giữ lịch sử).
     * Khóa nháp và khóa bị từ chối không hiển thị (khóa bị từ chối được báo qua email); bản ghi vẫn còn cho Admin.
     */
    public function scopeVisibleToTeacher($query)
    {
        return $query->where(function ($q) {
            $q->whereIn('courses.status', ['published', 'closed'])
                ->orWhere(fn ($w) => $w->where('courses.status', 'draft')->where('courses.approval_status', self::APPROVAL_PENDING));
        });
    }

    public function teacher()
    {
        return $this->belongsTo(TeacherProfile::class, 'teacher_id');
    }

    public function materials()
    {
        return $this->hasMany(CourseMaterial::class);
    }

    public function sessions()
    {
        return $this->hasMany(CourseSession::class)->orderBy('session_no');
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    /** Số chỗ đang bị chiếm (chờ gia sư xác nhận / đang học). */
    public function seatsTaken(): int
    {
        return $this->enrollments()->whereIn('status', Enrollment::SEAT_STATUSES)->count();
    }

    public function seatsLeft(): ?int
    {
        return $this->max_students === null ? null : max(0, $this->max_students - $this->seatsTaken());
    }

    /**
     * Khóa đã "bắt đầu" khi có buổi live không còn ở trạng thái scheduled hoặc buổi đầu đã tới giờ.
     * Quy tắc: chỉ cho đăng ký / xác nhận trước khi khóa bắt đầu => mọi học sinh đều học đủ n buổi live.
     */
    public function hasStarted(): bool
    {
        $sessions = $this->relationLoaded('sessions') ? $this->sessions : $this->sessions()->get();
        if ($sessions->isEmpty()) {
            return false;
        }

        return $sessions->contains(fn ($s) => $s->status !== 'scheduled')
            || $sessions->min('scheduled_at')->lte(now());
    }

    /** @param int $excludeSeats số chỗ của chính người đăng ký không tính là "đã chiếm" */
    public function isOpenForEnrollment(int $excludeSeats = 0): bool
    {
        return $this->status === 'published'
            && ! $this->hasStarted()
            && ($this->max_students === null || ($this->seatsTaken() - $excludeSeats) < $this->max_students)
            && (bool) $this->teacher?->canTeach();
    }
}
