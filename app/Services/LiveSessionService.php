<?php

namespace App\Services;

use App\Models\CourseSession;
use App\Models\Enrollment;
use App\Models\LiveSession;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * FR-18: bắt đầu / kết thúc buổi livestream, đo thời lượng thực tế và quyết định
 * buổi hoàn tất (>= min_session_minutes) hay bỏ lỡ.
 * Đã tích hợp LiveKit Cloud thật (mục 6): tạo phòng + ghi hình Egress trong start(),
 * dừng Egress trong end(). Token cho từng người vào phòng được cấp riêng ở CourseSessionController
 * (gia sư qua startLive/participantToken, học sinh qua join()) vì mỗi người cần identity = email riêng.
 * TODO nâng cao (không bắt buộc ngay): đăng ký webhook LiveKit "room finished"/"egress ended" để tính
 * thời lượng theo sự kiện thật thay vì tin nút "Kết thúc Live" của gia sư — xem mục 6.3.7.
 */
class LiveSessionService
{
    public function __construct(
        protected CourseSessionService $sessions,
        protected LiveKitService $liveKit,
        protected NotificationService $notifications,
    ) {}

    /**
     * Bắt đầu (hoặc vào lại) buổi live. Giữ nguyên chữ ký/giá trị trả về là LiveSession để tương thích caller cũ.
     *
     * NEW-02: model trả về mang cờ `wasRecentlyCreated` (cờ chuẩn của Eloquent, không lưu DB):
     *  - true  = lần bấm bắt đầu ĐẦU TIÊN, phòng vừa được tạo -> caller mới gửi thông báo cho học sinh;
     *  - false = gia sư bấm lại để kết nối lại phòng đang mở -> KHÔNG gửi lại thông báo.
     * Việc tạo dòng live_sessions nằm trong transaction có lockForUpdate trên course_sessions nên 2 request
     * đồng thời chỉ có đúng 1 request thấy "vừa tạo".
     */
    public function start(CourseSession $session): LiveSession
    {
        $live = DB::transaction(function () use ($session) {
            $session = CourseSession::whereKey($session->id)->lockForUpdate()->firstOrFail();

            abort_if($session->status !== 'scheduled', 409, 'Buổi học này đã được xử lý');

            $openBeforeMinutes = (int) config('giasu.live.open_before_minutes');
            $closesAt = $session->scheduled_at->copy()->addMinutes((int) config('giasu.live.missed_buffer_minutes'));

            if ($openBeforeMinutes >= 0) {
                $opensAt = $session->scheduled_at->copy()->subMinutes($openBeforeMinutes);
                abort_if(now()->lt($opensAt), 409, 'Chưa tới giờ bắt đầu buổi học (mở trước giờ hẹn '.$openBeforeMinutes.' phút)');
            }
            abort_if(now()->gt($closesAt), 409, 'Đã quá hạn bắt đầu buổi học, buổi này sẽ bị tính là bỏ lỡ');

            $existing = $session->liveSession;
            if ($existing) {
                abort_if($existing->ended_at !== null, 409, 'Buổi live đã kết thúc');

                return $existing; // bấm lại khi đang live => giữ nguyên phòng (vào lại sau khi rớt mạng)
            }

            return LiveSession::create([
                'course_session_id' => $session->id,
                'room_id' => (string) Str::uuid(),
                'started_at' => now(),
            ]);
        });

        // Gọi LiveKit NGOÀI transaction DB (gọi HTTP ra ngoài không nên giữ trong lock DB).
        // Idempotent: nếu phòng đã tồn tại (bấm lại "Live"), CreateRoom vẫn trả về phòng đó, không lỗi.
        $this->liveKit->createRoom($live->room_id);

        if (! $live->egress_id) {
            $egressId = $this->liveKit->startRoomCompositeEgress($live->room_id);
            if ($egressId) {
                $live->update(['egress_id' => $egressId]);
            }
        }

        $wasCreated = $live->wasRecentlyCreated;

        $live = $live->fresh();
        $live->wasRecentlyCreated = $wasCreated; // fresh() tạo instance mới nên phải mang cờ sang

        return $live;
    }

    /**
     * Kết thúc phiên & chốt trạng thái buổi học (completed / missed). $endedAt cho phép scheduler đóng phiên bị bỏ quên.
     *
     * Chống race (nút "Kết thúc" của gia sư vs scheduler vs bấm đúp): bước 1 khóa dòng live_sessions và ghi ended_at
     * trong 1 transaction -> chỉ MỘT tiến trình thắng, các tiến trình còn lại nhận 409. LiveKit (HTTP ngoài) được
     * gọi SAU khi đã chốt, ngoài transaction; lỗi LiveKit không làm mất việc chốt buổi học.
     */
    public function end(CourseSession $session, ?CarbonInterface $endedAt = null): CourseSession
    {
        [$live, $minutes] = DB::transaction(function () use ($session, $endedAt) {
            $live = LiveSession::where('course_session_id', $session->id)->lockForUpdate()->first();
            abort_if(! $live || ! $live->started_at, 409, 'Buổi live chưa được bắt đầu');
            abort_if($live->ended_at !== null, 409, 'Buổi live đã kết thúc');

            $cap = $live->started_at->copy()->addMinutes((int) config('giasu.live.auto_close_minutes'));
            $endedAt = $endedAt ?? now();
            if ($endedAt->gt($cap)) {
                $endedAt = $cap;
            }

            $minutes = (int) floor($live->started_at->diffInMinutes($endedAt));

            $live->update(['ended_at' => $endedAt]);
            CourseSession::whereKey($session->id)->update(['duration_minutes' => $minutes]);

            return [$live, $minutes];
        });

        // Dừng ghi hình + đóng phòng thật (mục 6.3.5/6.3.6). Có độ trễ đóng file phía LiveKit nên recording_url
        // có thể chưa có ngay; nếu null, coi như "đang xử lý" — nên có webhook để cập nhật sau (mục 6.3.7).
        $recordingUrl = null;
        if ($live->egress_id) {
            $recordingUrl = $this->liveKit->stopEgress($live->egress_id);
        }
        $this->liveKit->deleteRoom($live->room_id);

        if ($recordingUrl) {
            $live->update(['recording_url' => $recordingUrl]);
        }

        $session = $this->settle($session->fresh());

        // Thông báo "bản ghi sẵn sàng" cho học sinh (mục 1.3, học sinh #4) — chỉ khi Egress trả URL ngay;
        // nếu LiveKit xử lý trễ, recording_url sẽ null ở đây -> cần webhook để bắt đúng thời điểm thật (mục 6.3.7).
        if ($recordingUrl) {
            $session->loadMissing('course');
            Enrollment::where('course_id', $session->course_id)->where('status', 'active')
                ->with('student')->get()->each(function (Enrollment $e) use ($session) {
                    if ($e->student) {
                        $this->notifications->notify(
                            $e->student, 'student.recording_ready', 'Bản ghi buổi live đã sẵn sàng',
                            "Buổi ".($session->title ?: "live {$session->session_no}")." của khóa {$session->course->subject} đã có thể xem lại.",
                            null
                        );
                    }
                });
        }

        return $session->fresh();
    }

    /**
     * Chốt buổi đã có phiên live kết thúc: đủ thời lượng -> completed, thiếu -> missed. Idempotent (các hàm bên dưới
     * tự khóa dòng và bỏ qua buổi không còn 'scheduled'), nên scheduler có thể gọi lại để cứu buổi bị kẹt
     * nếu tiến trình chết giữa bước chốt ended_at và bước đổi trạng thái.
     */
    public function settle(CourseSession $session): CourseSession
    {
        if ($session->isValidDuration()) {
            $this->sessions->completeSession($session);
        } else {
            $this->sessions->markMissed($session);
        }

        return $session->fresh();
    }
}