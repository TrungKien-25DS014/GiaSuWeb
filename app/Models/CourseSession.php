<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class CourseSession extends Model
{
    use HasUuids;

    protected $fillable = [
        'course_id', 'session_no', 'title', 'scheduled_at', 'duration_minutes', 'status', 'reminder_sent_at',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'reminder_sent_at' => 'datetime',
        'session_no' => 'integer',
        'duration_minutes' => 'integer',
    ];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function liveSession()
    {
        return $this->hasOne(LiveSession::class);
    }

    public function materials()
    {
        return $this->hasMany(CourseSessionMaterial::class, 'session_id');
    }

    /** Các buổi học thuộc khóa của 1 gia sư (theo teacher_profiles.id). */
    public function scopeOfTeacher($query, string $teacherId)
    {
        return $query->whereHas('course', fn ($q) => $q->where('teacher_id', $teacherId));
    }

    // ------------------------------------------------------------------ ĐỊNH NGHĨA DUY NHẤT cho lịch dạy của gia sư
    // Trang chủ (server render), số liệu hero, GET /teacher/sessions/upcoming và /teacher/sessions/calendar đều đi qua
    // các scope dưới đây để danh sách, số liệu và calendar không bao giờ mâu thuẫn nhau.

    /** Buổi học thuộc các khóa ĐANG MỞ (status = published) của 1 gia sư. Khóa chờ duyệt, bị từ chối, nháp, đã đóng không tính. */
    public function scopeOfOpenCoursesOf($query, string $teacherId)
    {
        return $query->whereHas('course', fn ($q) => $q->where('teacher_id', $teacherId)->where('status', 'published'));
    }

    /**
     * "Buổi dạy sắp tới": buổi `scheduled` của khóa đang mở, từ (bây giờ - thời gian đệm bỏ lỡ) trở đi.
     * Buổi đã qua giờ hẹn nhưng còn trong thời gian đệm vẫn tính (hiện nhãn "Quá giờ, chưa bắt đầu") để gia sư kịp bấm Live.
     */
    public function scopeUpcomingOf($query, string $teacherId)
    {
        return $query->ofOpenCoursesOf($teacherId)
            ->where('status', 'scheduled')
            ->where('scheduled_at', '>=', now()->subMinutes((int) config('giasu.live.missed_buffer_minutes', 180)));
    }

    /** "Buổi hôm nay": buổi sắp tới (định nghĩa ở trên) có giờ hẹn trong ngày hôm nay theo múi giờ ứng dụng. */
    public function scopeTodayOf($query, string $teacherId)
    {
        return $query->upcomingOf($teacherId)
            ->whereBetween('scheduled_at', [now()->startOfDay(), now()->endOfDay()]);
    }

    /**
     * Trạng thái hiển thị cho gia sư: upcoming | overdue (quá giờ, chưa bắt đầu) | live | completed | missed | cancelled.
     * Cần liveSession đã eager load.
     */
    public function scheduleState(): string
    {
        $state = $this->displayStatus();

        return $state === 'upcoming' && $this->scheduled_at->isPast() ? 'overdue' : $state;
    }

    public static function scheduleStateLabel(string $state): string
    {
        return $state === 'overdue' ? 'Quá giờ, chưa bắt đầu' : self::displayStatusLabel($state);
    }

    /**
     * Dạng gọn dùng cho lịch dạy trên trang chủ gia sư. `day`/`time` được tính theo múi giờ của ứng dụng
     * (APP_TIMEZONE) để trình duyệt không phải tự quy đổi múi giờ khi gom buổi học theo ngày.
     */
    public function toCalendarArray(?int $planned = null): array
    {
        $state = $this->scheduleState();

        return [
            'id' => $this->id,
            'course_id' => $this->course_id,
            'subject' => $this->course?->subject,
            'session_no' => $this->session_no,
            'title' => $this->title,
            'status' => $this->status,
            'day' => $this->scheduled_at->format('Y-m-d'),
            'time' => $this->scheduled_at->format('H:i'),
            'scheduled_at' => $this->scheduled_at->toIso8601String(),
            // Bổ sung (không đổi các khóa cũ): giờ kết thúc (thực tế nếu đã xong, ngược lại dự kiến) và trạng thái hiển thị.
            'end_time' => $this->endsAt($planned)->format('H:i'),
            'end_estimated' => $this->isDurationEstimated(),
            'state' => $state,
            'state_label' => self::scheduleStateLabel($state),
        ];
    }

    // ------------------------------------------------------------------ Hiển thị cho học sinh (R1 / R3)
    // Không đụng toCalendarArray() (phía gia sư đang dùng).

    /** Thời lượng dùng để hiển thị: thực tế nếu buổi đã kết thúc, ngược lại là thời lượng dự kiến (min_session_minutes). */
    public function displayMinutes(?int $planned = null): int
    {
        // $planned: thời lượng dự kiến đã tra sẵn (1 lần cho cả danh sách) để không truy vấn cấu hình cho từng buổi.
        return $this->duration_minutes && $this->duration_minutes > 0 ? (int) $this->duration_minutes : ($planned ?? self::minValidMinutes());
    }

    /** Giờ kết thúc (thực tế hoặc dự kiến) = scheduled_at + displayMinutes(). */
    public function endsAt(?int $planned = null): Carbon
    {
        return $this->scheduled_at->copy()->addMinutes($this->displayMinutes($planned));
    }

    /** true nếu thời lượng là số dự kiến (buổi chưa kết thúc). */
    public function isDurationEstimated(): bool
    {
        return ! ($this->status === 'completed' && $this->duration_minutes > 0);
    }

    /**
     * Trạng thái hiển thị: upcoming | live | completed | missed | cancelled.
     * Cần liveSession đã eager load. Không ghi gì vào DB: buổi `scheduled` quá giờ lâu mà gia sư chưa mở live
     * được hiển thị là "missed" (khớp cửa sổ missed_buffer_minutes mà scheduler dùng để đánh dấu bỏ lỡ).
     */
    public function displayStatus(): string
    {
        if ($this->liveSession?->isOpen()) {
            return 'live';
        }
        if (in_array($this->status, ['completed', 'missed', 'cancelled'], true)) {
            return $this->status;
        }
        $limit = $this->scheduled_at->copy()->addMinutes((int) config('giasu.live.missed_buffer_minutes', 180));

        return now()->gt($limit) ? 'missed' : 'upcoming';
    }

    public static function displayStatusLabel(string $status): string
    {
        return [
            'upcoming' => 'Chưa diễn ra', 'live' => 'Đang diễn ra', 'completed' => 'Hoàn tất',
            'missed' => 'Bỏ lỡ', 'cancelled' => 'Đã hủy',
        ][$status] ?? $status;
    }

    public function hasRecording(): bool
    {
        return $this->status === 'completed' && ! empty($this->liveSession?->recording_url);
    }

    /** Thời lượng tối thiểu (phút) để buổi live hợp lệ – Admin chỉnh được (FR-25). */
    public static function minValidMinutes(): int
    {
        return (int) SystemConfig::getValue('min_session_minutes', 120);
    }

    public function isValidDuration(): bool
    {
        return $this->duration_minutes !== null && $this->duration_minutes >= self::minValidMinutes();
    }
}
