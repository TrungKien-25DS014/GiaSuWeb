<?php

namespace Tests\Feature;

use App\Models\LiveSession;
use App\Models\Notification;
use App\Services\CourseSessionService;
use App\Services\LiveKitService;
use App\Services\LiveRecordingCleanupService;
use App\Services\LiveSessionService;
use Tests\TestCase;

/**
 * NEW-02: thông báo "buổi live vừa bắt đầu" chỉ gửi ở lần bắt đầu đầu tiên; gia sư bấm lại để kết nối lại
 * phòng đang mở thì không gửi lại. Kèm smoke test resolve các service live qua container (NEW-01).
 */
class LiveStartNotificationTest extends TestCase
{
    protected function liveStartedCount($student): int
    {
        return Notification::where('user_id', $student->id)->where('type', 'student.live_started')->count();
    }

    public function test_start_live_twice_notifies_each_active_student_only_once(): void
    {
        $teacher = $this->makeTeacher();
        $course = $this->makeCourse($teacher);
        $s = $course->sessions->first();

        $a = $this->makeStudent();
        $b = $this->makeStudent();
        $this->enrollActive($a, $course);
        $this->enrollActive($b, $course);
        $pending = $this->makeStudent();
        $this->registerAs($pending, $course); // chưa được xác nhận -> không phải học sinh active

        $this->travelTo($s->scheduled_at->copy()->subMinutes(10));

        $first = $this->as($teacher)->postJson("/api/course-sessions/{$s->id}/start-live")->assertOk();
        $this->assertSame(1, $this->liveStartedCount($a));
        $this->assertSame(1, $this->liveStartedCount($b));

        // Gia sư bấm lại (rớt mạng, vào lại phòng): cùng phòng, KHÔNG gửi thêm thông báo.
        $second = $this->as($teacher)->postJson("/api/course-sessions/{$s->id}/start-live")->assertOk();
        $this->assertSame($first->json('room_id'), $second->json('room_id'));
        $this->assertNotEmpty($second->json('livekit_token'), 'Lần bấm lại vẫn phải được cấp token để vào lại phòng');

        $this->assertSame(1, $this->liveStartedCount($a));
        $this->assertSame(1, $this->liveStartedCount($b));
        $this->assertSame(0, $this->liveStartedCount($pending));
        $this->assertSame(1, LiveSession::where('course_session_id', $s->id)->count());
    }

    public function test_response_does_not_leak_internal_notification_flag(): void
    {
        $teacher = $this->makeTeacher();
        $s = $this->makeCourse($teacher)->sessions->first();
        $this->travelTo($s->scheduled_at->copy()->subMinutes(10));

        $this->as($teacher)->postJson("/api/course-sessions/{$s->id}/start-live")
            ->assertOk()->assertJsonMissingPath('wasRecentlyCreated')->assertJsonStructure(['room_id', 'livekit_host', 'livekit_token']);
    }

    public function test_service_flags_creation_only_on_first_call(): void
    {
        $teacher = $this->makeTeacher();
        $s = $this->makeCourse($teacher)->sessions->first();
        $this->travelTo($s->scheduled_at->copy()->subMinutes(10));

        $svc = app(LiveSessionService::class);
        $first = $svc->start($s);
        $again = $svc->start($s->fresh());

        $this->assertTrue($first->wasRecentlyCreated);
        $this->assertFalse($again->wasRecentlyCreated);
        $this->assertSame($first->id, $again->id);
    }

    public function test_live_can_start_earlier_when_opening_window_is_disabled(): void
    {
        $teacher = $this->makeTeacher();
        $session = $this->makeCourse($teacher)->sessions->first();
        config(['giasu.live.open_before_minutes' => -1]);
        $this->travelTo($session->scheduled_at->copy()->subHours(2));

        $live = app(LiveSessionService::class)->start($session);

        $this->assertSame($session->id, $live->course_session_id);
    }

    public function test_live_services_resolve_from_container_with_their_dependencies(): void
    {
        $this->assertInstanceOf(LiveRecordingCleanupService::class, app(LiveRecordingCleanupService::class));
        $this->assertInstanceOf(CourseSessionService::class, app(CourseSessionService::class));
        $this->assertInstanceOf(LiveSessionService::class, app(LiveSessionService::class));
        $this->assertInstanceOf(LiveKitService::class, app(LiveKitService::class));
    }
}