<?php

namespace App\Console\Commands;

use App\Models\CourseSession;
use App\Models\LiveSession;
use App\Services\CourseSessionService;
use App\Services\LiveSessionService;
use Illuminate\Console\Command;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * NFR-5: (1) đóng các phiên live bị quên bấm "Kết thúc"; (2) quét buổi đã quá giờ (hẹn + buffer)
 * mà vẫn "scheduled" và không có phiên live đang chạy -> tự đánh dấu missed + kiểm tra nghỉ ngang.
 * Idempotent: chạy lại bao nhiêu lần cũng an toàn.
 */
class DetectMissedSessions extends Command
{
    protected $signature = 'schedule:detect-missed-sessions {--buffer-minutes= : Số phút chờ sau giờ hẹn (mặc định theo config/giasu.php)}';

    protected $description = 'Đóng phiên live bị bỏ quên và đánh dấu các buổi live bị bỏ lỡ';

    public function handle(CourseSessionService $service, LiveSessionService $live): int
    {
        $autoClose = (int) config('giasu.live.auto_close_minutes');
        $closed = 0;

        // get() trước rồi mới lặp: ->each() phân trang theo offset sẽ BỎ SÓT bản ghi khi ta đổi chính cột đang lọc (ended_at).
        $stale = LiveSession::whereNull('ended_at')->whereNotNull('started_at')
            ->where('started_at', '<=', now()->subMinutes($autoClose))
            ->with('courseSession')
            ->get();

        foreach ($stale as $l) {
            if (! $l->courseSession) {
                continue;
            }
            try {
                $live->end($l->courseSession);
                $closed++;
            } catch (HttpException $e) {
                // 409: đã được gia sư/tiến trình khác kết thúc trong lúc quét -> bỏ qua, không làm chết cả lượt chạy.
                $this->line("Bỏ qua live {$l->id}: ".$e->getMessage());
            } catch (Throwable $e) {
                report($e);
                $this->error("Lỗi khi đóng live {$l->id}: ".$e->getMessage());
            }
        }

        // Cứu các buổi còn 'scheduled' nhưng phiên live ĐÃ kết thúc (tiến trình từng chết giữa chừng): chốt theo thời lượng thật,
        // không được đánh missed oan.
        CourseSession::where('status', 'scheduled')
            ->whereHas('liveSession', fn ($q) => $q->whereNotNull('ended_at'))
            ->get()
            ->each(function (CourseSession $cs) use ($live) {
                try {
                    $live->settle($cs);
                } catch (Throwable $e) {
                    report($e);
                }
            });

        $buffer = (int) ($this->option('buffer-minutes') ?: config('giasu.live.missed_buffer_minutes'));

        $sessions = CourseSession::where('status', 'scheduled')
            ->where('scheduled_at', '<=', now()->subMinutes($buffer))
            ->whereDoesntHave('liveSession', fn ($q) => $q->whereNull('ended_at')->whereNotNull('started_at'))
            ->get();

        $missed = 0;
        foreach ($sessions as $session) {
            try {
                if ($service->markMissed($session)) {
                    $missed++;
                    $this->line("Đã đánh dấu missed: session {$session->id}");
                }
            } catch (Throwable $e) {
                report($e); // 1 buổi lỗi không chặn các buổi còn lại
            }
        }

        $this->info("Đóng {$closed} phiên live bỏ quên; đánh dấu {$missed} buổi bỏ lỡ.");

        return self::SUCCESS;
    }
}
