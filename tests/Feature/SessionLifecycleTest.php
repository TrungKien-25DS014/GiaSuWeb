<?php

namespace Tests\Feature;

use App\Models\CourseSession;
use App\Services\CourseSessionService;
use Tests\TestCase;

class SessionLifecycleTest extends TestCase
{
    /** Gia sư dạy trọn 1 buổi: start-live đúng giờ, kết thúc sau $minutes phút. */
    protected function teach(CourseSession $session, int $minutes): void
    {
        $teacher = $session->course->teacher->user;

        $this->travelTo($session->scheduled_at->copy()->subMinutes(5));
        $this->as($teacher)->postJson("/api/course-sessions/{$session->id}/start-live")->assertOk();
        $this->travelTo($session->scheduled_at->copy()->subMinutes(5)->addMinutes($minutes));
        $this->as($teacher)->postJson("/api/course-sessions/{$session->id}/end-live")->assertOk();
    }

    public function test_start_live_time_window_rules(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $s = $course->sessions->first();

        $this->as($t)->postJson("/api/course-sessions/{$s->id}/start-live")->assertStatus(409); // quá sớm

        $this->travelTo($s->scheduled_at->copy()->subMinutes(10));
        $this->as($t)->postJson("/api/course-sessions/{$s->id}/start-live")->assertOk()->assertJsonStructure(['room_id']);
        $room = $this->as($t)->postJson("/api/course-sessions/{$s->id}/start-live")->assertOk()->json('room_id'); // bấm lại = vào lại cùng phòng
        $this->assertNotEmpty($room);

        $this->as($this->makeTeacher())->postJson("/api/course-sessions/{$s->id}/start-live")->assertStatus(403);

        $s2 = $course->sessions[1];
        $this->travelTo($s2->scheduled_at->copy()->addHours(4)); // quá hạn (buffer 180')
        $this->as($t)->postJson("/api/course-sessions/{$s2->id}/start-live")->assertStatus(409);
    }

    public function test_approved_teacher_can_start_live_on_a_draft_course_for_demo(): void
    {
        $teacher = $this->makeTeacher();
        $session = $this->makeCourse($teacher, 1, ['status' => 'draft'])->sessions->first();
        $this->travelTo($session->scheduled_at->copy()->subMinutes(5));

        $this->as($teacher)->postJson("/api/course-sessions/{$session->id}/start-live")->assertOk();
    }

    public function test_end_live_requires_started_and_valid_duration_completes_session(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $this->enrollActive($this->makeStudent(), $course);
        $s = $course->sessions->first();

        $this->as($t)->postJson("/api/course-sessions/{$s->id}/end-live")->assertStatus(409); // chưa start

        $this->teach($s, 125);

        $s->refresh();
        $this->assertSame('completed', $s->status);
        $this->assertSame(125, $s->duration_minutes);

        $this->as($t)->postJson("/api/course-sessions/{$s->id}/end-live")->assertStatus(409); // đã kết thúc
    }

    public function test_short_session_is_missed_and_counted_for_the_student(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $enrollment = $this->enrollActive($this->makeStudent(), $course);
        $s = $course->sessions->first();

        $this->teach($s, 90); // < 120 phút

        $this->assertSame('missed', $s->fresh()->status);
        $this->assertSame(1, $enrollment->fresh()->missed_session_count);
    }

    public function test_min_session_minutes_is_configurable(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $this->enrollActive($this->makeStudent(), $course);
        $this->setConfig('min_session_minutes', 60);

        $this->teach($course->sessions->first(), 70);

        $this->assertSame('completed', $course->sessions->first()->fresh()->status);
    }

    public function test_missed_session_is_counted_for_every_active_student(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $enrollments = collect(range(1, 3))->map(fn () => $this->enrollActive($this->makeStudent(), $course));

        $this->teach($course->sessions[0], 130);   // hoàn tất
        $this->teach($course->sessions[1], 10);    // bỏ lỡ: ghi nhận cho CẢ 3 học sinh

        $enrollments->each(fn ($e) => $this->assertSame(1, $e->fresh()->missed_session_count));
    }

    public function test_exceeding_missed_threshold_abandons_course(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t, 6);
        $a = $this->enrollActive($this->makeStudent(), $course);
        $b = $this->enrollActive($this->makeStudent(), $course);

        // 4 buổi lỡ liên tiếp (ngưỡng 3 => buổi thứ 4 vượt ngưỡng). Scheduler quét theo giờ hẹn + 3 tiếng.
        foreach (range(0, 3) as $i) {
            $this->travelTo($course->sessions[$i]->scheduled_at->copy()->addHours(4));
            $this->artisan('schedule:detect-missed-sessions')->assertSuccessful();
        }

        $course->refresh();
        $this->assertSame('closed', $course->status);
        $this->assertNotNull($course->abandoned_at);
        $this->assertSame(['abandoned', 'abandoned'], [$a->fresh()->status, $b->fresh()->status]);
        $this->assertTrue($a->fresh()->material_access_expires_at->isFuture());

        // Các buổi còn lại bị huỷ
        $this->assertSame(2, $course->sessions()->where('status', 'cancelled')->count());
        $this->assertSame(4, $course->sessions()->where('status', 'missed')->count());

        // Scheduler chạy lại: không có gì thay đổi
        $this->artisan('schedule:detect-missed-sessions')->assertSuccessful();
        $this->assertSame(4, $course->sessions()->where('status', 'missed')->count());
    }

    public function test_threshold_is_configurable_and_exactly_threshold_misses_do_not_abandon(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t, 6);
        $this->enrollActive($this->makeStudent(), $course);

        foreach (range(0, 2) as $i) { // đúng 3 buổi lỡ = ngưỡng => CHƯA nghỉ ngang
            $this->travelTo($course->sessions[$i]->scheduled_at->copy()->addHours(4));
            $this->artisan('schedule:detect-missed-sessions');
        }
        $this->assertNull($course->fresh()->abandoned_at);
        $this->assertSame('published', $course->fresh()->status);

        $this->travelTo($course->sessions[3]->scheduled_at->copy()->addHours(4));
        $this->artisan('schedule:detect-missed-sessions');
        $this->assertNotNull($course->fresh()->abandoned_at);
    }

    public function test_finishing_all_sessions_completes_enrollments_and_closes_course(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t, 3);
        $e = $this->enrollActive($this->makeStudent(), $course);

        foreach ($course->sessions as $s) {
            $this->teach($s, 120);
        }

        $this->assertSame('completed', $e->fresh()->status);
        $this->assertSame('closed', $course->fresh()->status);
    }

    public function test_forgotten_live_is_auto_closed_and_open_lives_are_not_marked_missed(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $this->enrollActive($this->makeStudent(), $course);
        $s = $course->sessions->first();

        $this->travelTo($s->scheduled_at->copy()->subMinutes(2));
        $this->as($t)->postJson("/api/course-sessions/{$s->id}/start-live")->assertOk();

        // 4 giờ sau giờ hẹn: đang live (chưa bấm kết thúc) => scheduler KHÔNG được đánh dấu bỏ lỡ
        $this->travelTo($s->scheduled_at->copy()->addHours(4));
        $this->artisan('schedule:detect-missed-sessions')->assertSuccessful();
        $this->assertSame('scheduled', $s->fresh()->status);

        // Quá 5 giờ kể từ lúc bắt đầu: tự đóng, tính thời lượng tối đa 300 phút => hợp lệ
        $this->travelTo($s->scheduled_at->copy()->addHours(6));
        $this->artisan('schedule:detect-missed-sessions')->assertSuccessful();
        $s->refresh();
        $this->assertSame('completed', $s->status);
        $this->assertSame(300, $s->duration_minutes);
    }

    public function test_sessions_without_active_students_can_still_close(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t, 2);

        $this->travelTo($course->sessions[0]->scheduled_at->copy()->addHours(4));
        $this->artisan('schedule:detect-missed-sessions')->assertSuccessful();

        $this->assertSame('missed', $course->sessions[0]->fresh()->status);
        $this->assertNull($course->fresh()->abandoned_at);
    }

    public function test_service_calls_are_idempotent(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $this->enrollActive($this->makeStudent(), $course);
        $s = $course->sessions->first();

        $svc = app(CourseSessionService::class);
        $this->assertTrue($svc->completeSession($s));
        $this->assertFalse($svc->completeSession($s));
        $this->assertFalse($svc->markMissed($s));
    }

    public function test_student_join_requires_active_enrollment_and_open_live(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $student = $this->makeStudent();
        $s = $course->sessions->first();

        $this->as($student)->postJson("/api/course-sessions/{$s->id}/join")->assertStatus(403);

        $this->enrollActive($student, $course);
        $this->as($student)->postJson("/api/course-sessions/{$s->id}/join")->assertStatus(409); // chưa live

        $this->travelTo($s->scheduled_at->copy()->subMinutes(5));
        $this->as($t)->postJson("/api/course-sessions/{$s->id}/start-live")->assertOk();
        $this->as($student)->postJson("/api/course-sessions/{$s->id}/join")->assertOk()->assertJsonStructure(['room_id']);
    }

    public function test_admin_manual_complete_and_mark_missed_endpoints(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $this->enrollActive($this->makeStudent(), $course);

        $this->as($t)->postJson("/api/admin/course-sessions/{$course->sessions[0]->id}/complete")->assertStatus(403);
        $this->as($this->admin)->postJson("/api/admin/course-sessions/{$course->sessions[0]->id}/complete")->assertOk()->assertJsonPath('status', 'completed');
        $this->as($this->admin)->postJson("/api/admin/course-sessions/{$course->sessions[1]->id}/mark-missed")->assertOk()->assertJsonPath('status', 'missed');
    }

    public function test_enrollment_detail_shows_progress(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $student = $this->makeStudent();
        $e = $this->enrollActive($student, $course);
        $this->teach($course->sessions[0], 130);
        $this->teach($course->sessions[1], 5);

        $res = $this->as($student)->getJson("/api/enrollments/{$e->id}")->assertOk();
        $this->assertTrue($res->json('can_view_materials'));
        $res->assertJsonMissingPath('paid_amount')->assertJsonMissingPath('refunded_total');

        $mine = $this->as($student)->getJson('/api/my-courses')->assertOk();
        $this->assertSame(['total' => 5, 'completed' => 1, 'missed' => 1], $mine->json('0.progress'));

        $this->as($this->makeStudent())->getJson("/api/enrollments/{$e->id}")->assertStatus(403);
        $this->as($t)->getJson("/api/enrollments/{$e->id}")->assertOk();
        $this->as($t)->getJson('/api/teacher/enrollments?status=active')->assertOk()->assertJsonPath('total', 1);
    }
}
