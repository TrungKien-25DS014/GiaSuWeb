<?php

namespace App\Console\Commands;

use App\Models\CourseSession;
use App\Models\Enrollment;
use App\Services\NotificationService;
use Illuminate\Console\Command;

/**
 * Mục 1.3.5: nhắc trước giờ 1 buổi live sắp diễn ra — cho cả gia sư (điểm 5) và học sinh (điểm 3).
 * Chạy mỗi 5 phút; dùng field CourseSession.reminder_sent_at để đảm bảo mỗi buổi chỉ nhắc đúng 1 lần
 * (không có field này trong schema gốc — nếu chưa migrate, job vẫn chạy được nhờ check ->whereNull()
 * phía model nhưng NÊN thêm cột reminder_sent_at (timestamp nullable) vào course_sessions khi triển khai thật).
 */
class NotifyUpcomingLiveSessions extends Command
{
    protected $signature = 'schedule:notify-upcoming-live {--minutes-before=15 : Nhắc trước bao nhiêu phút}';

    protected $description = 'Nhắc gia sư + học sinh active trước giờ 1 buổi live sắp diễn ra';

    public function handle(NotificationService $notifications): int
    {
        $minutesBefore = (int) $this->option('minutes-before');
        // Buổi nằm trong khoảng [bây giờ, bây giờ + N phút]. reminder_sent_at đảm bảo mỗi buổi chỉ nhắc 1 lần, nên
        // cửa sổ rộng này không gây nhắc trùng, và không sót buổi khi scheduler chạy trễ / buổi tạo sát giờ.
        $windowStart = now();
        $windowEnd = now()->addMinutes($minutesBefore);

        $sessions = CourseSession::where('status', 'scheduled')
            ->whereBetween('scheduled_at', [$windowStart, $windowEnd])
            ->whereNull('reminder_sent_at')
            ->with('course.teacher.user')
            ->get();

        $count = 0;
        foreach ($sessions as $session) {
            $course = $session->course;
            if (! $course) {
                continue;
            }

            // Chiếm quyền nhắc nguyên tử: 2 lượt chạy chồng nhau không thể cùng gửi thông báo cho 1 buổi.
            $claimed = CourseSession::whereKey($session->id)->whereNull('reminder_sent_at')->update(['reminder_sent_at' => now()]);
            if ($claimed === 0) {
                continue;
            }

            $label = 'Buổi '.$session->session_no.($session->title ? ': '.$session->title : '').' ('.$course->subject.')';

            if ($course->teacher?->user) {
                $notifications->notify(
                    $course->teacher->user, 'teacher.live_upcoming', 'Sắp tới giờ buổi live',
                    "{$label} sẽ bắt đầu lúc {$session->scheduled_at->format('H:i d/m/Y')}.",
                    route('teacher.courses.show', ['course' => $course->id])
                );
            }

            Enrollment::where('course_id', $course->id)->where('status', 'active')
                ->with('student')->get()->each(function (Enrollment $e) use ($notifications, $label, $session) {
                    if ($e->student) {
                        $notifications->notify(
                            $e->student, 'student.live_upcoming', 'Sắp tới giờ buổi live',
                            "{$label} sẽ bắt đầu lúc {$session->scheduled_at->format('H:i d/m/Y')}.",
                            null
                        );
                    }
                });

            $count++;
        }

        $this->info("Đã nhắc {$count} buổi live sắp diễn ra.");

        return self::SUCCESS;
    }
}
