<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseSession;
use App\Models\Enrollment;
use App\Models\LiveSession;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Thời khóa biểu học sinh (/student/schedule, GET /api/my-schedule) + các trường mới của API chi tiết khóa (R1, R3). */
class StudentScheduleTest extends TestCase
{
    private const TZ = 'Asia/Ho_Chi_Minh';

    protected function setUp(): void
    {
        parent::setUp();
        // Thứ Tư 18/11/2026 10:00 (giờ VN). Tuần này: Thứ Hai 2026-11-16 đến Chủ Nhật 2026-11-22.
        Carbon::setTestNow(Carbon::parse('2026-11-18 10:00:00', self::TZ));
        $this->setConfig('min_session_minutes', '120'); // thời lượng dự kiến cho buổi chưa diễn ra
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<int, array{0:string,1?:string}> $slots [['2026-11-18 19:00', 'scheduled'], ...] */
    private function courseWith(User $teacher, string $subject, array $slots): Course
    {
        $course = $this->makeCourse($teacher, 1, ['subject' => $subject]);
        $course->sessions()->delete();
        foreach ($slots as $i => $slot) {
            $course->sessions()->create([
                'session_no' => $i + 1,
                'scheduled_at' => Carbon::parse($slot[0], self::TZ),
                'status' => $slot[1] ?? 'scheduled',
            ]);
        }

        return $course->fresh('sessions');
    }

    private function enroll(User $student, Course $course, string $status = 'active'): Enrollment
    {
        return Enrollment::create(['course_id' => $course->id, 'student_id' => $student->id, 'status' => $status, 'confirmed_at' => $status === 'active' ? now() : null]);
    }

    private function week(User $student, ?string $week = '2026-11-18')
    {
        return $this->as($student)->getJson('/api/my-schedule'.($week ? "?week={$week}" : ''));
    }

    // ------------------------------------------------------------------ Quyền truy cập

    public function test_guest_is_redirected_to_login_and_other_roles_are_blocked(): void
    {
        $this->asGuest()->getJson('/api/my-schedule')->assertUnauthorized();
        $this->get('/student/schedule')->assertRedirect(route('login'));

        $teacher = $this->makeTeacher();
        $this->actingAs($teacher)->get('/student/schedule')->assertRedirect();
        $this->actingAs($this->admin)->get('/student/schedule')->assertRedirect();

        $this->as($teacher)->getJson('/api/my-schedule')->assertForbidden();
        $this->as($this->admin)->getJson('/api/my-schedule')->assertForbidden();
    }

    public function test_schedule_url_redirects_to_active_schedule_tab_with_embedded_data(): void
    {
        $student = $this->makeStudent();
        $teacher = $this->makeTeacher();
        $this->enroll($student, $this->courseWith($teacher, 'Vật lý 12', [['2026-11-18 19:00']]));

        $target = route('student.courses', ['tab' => 'schedule', 'week' => '2026-11-18']);
        $this->actingAs($student)->get('/student/schedule?week=2026-11-18')->assertRedirect($target);
        $this->get($target)
            ->assertOk()
            ->assertViewHas('activeTab', 'schedule')
            ->assertSee('css/student-schedule.css', false)
            ->assertSee('js/student-schedule.js', false)
            ->assertSee('"week_start":"2026-11-16"', false);
    }

    public function test_invalid_week_param_falls_back_on_page_and_is_rejected_by_api(): void
    {
        $student = $this->makeStudent();

        $target = route('student.courses', ['tab' => 'schedule', 'week' => 'khong-hop-le']);
        $this->actingAs($student)->get('/student/schedule?week=khong-hop-le')->assertRedirect($target);
        $this->get($target)->assertOk()->assertSee('"week_start":"2026-11-16"', false);
        $this->week($student, 'abc')->assertStatus(422);
    }

    // ------------------------------------------------------------------ Dữ liệu đúng phạm vi

    public function test_student_only_sees_own_sessions_and_no_private_data_leaks(): void
    {
        $teacher = $this->makeTeacher([], ['full_name' => 'Thầy Lan', 'email' => 'thay.lan@test.local']);
        $mine = $this->makeStudent();
        $other = $this->makeStudent();

        $this->enroll($mine, $this->courseWith($teacher, 'Toán của tôi', [['2026-11-19 19:00']]));
        $this->enroll($other, $this->courseWith($teacher, 'Lý của bạn khác', [['2026-11-19 20:00']]));

        $res = $this->week($mine)->assertOk();
        $this->assertSame(['Toán của tôi'], collect($res->json('sessions'))->pluck('subject')->all());
        $this->assertSame('Thầy Lan', $res->json('sessions.0.teacher_name'));
        $res->assertDontSee('thay.lan@test.local');
        $this->assertStringNotContainsString('recording_url', $res->getContent());
        $this->assertStringNotContainsString('Lý của bạn khác', $res->getContent());
    }

    public function test_filters_by_week_orders_by_time_and_uses_vietnam_timezone(): void
    {
        $student = $this->makeStudent();
        $teacher = $this->makeTeacher();
        $this->enroll($student, $this->courseWith($teacher, 'Hóa 12', [
            ['2026-11-15 23:30'],  // CN tuần trước: ngoài khoảng
            ['2026-11-22 21:00'],  // CN tuần này: trong khoảng
            ['2026-11-16 00:15'],  // T2 00:15: trong khoảng (sát đầu tuần, kiểm tra múi giờ)
            ['2026-11-23 00:05'],  // T2 tuần sau: ngoài khoảng
        ]));

        $res = $this->week($student)->assertOk();

        $this->assertSame('2026-11-16', $res->json('week_start'));
        $this->assertSame('2026-11-22', $res->json('week_end'));
        $this->assertSame('2026-11-09', $res->json('prev_week'));
        $this->assertSame('2026-11-23', $res->json('next_week'));
        $this->assertSame(['2026-11-16', '2026-11-22'], collect($res->json('sessions'))->pluck('day')->all());
        $this->assertSame(['00:15', '21:00'], collect($res->json('sessions'))->pluck('start_time')->all());
    }

    public function test_pending_is_shown_with_flag_but_rejected_and_cancelled_are_not(): void
    {
        $student = $this->makeStudent();
        $teacher = $this->makeTeacher();
        $this->enroll($student, $this->courseWith($teacher, 'Đang học', [['2026-11-18 19:00']]));
        $this->enroll($student, $this->courseWith($teacher, 'Chờ xác nhận', [['2026-11-19 19:00']]), 'pending_confirmation');
        $this->enroll($student, $this->courseWith($teacher, 'Bị từ chối', [['2026-11-20 19:00']]), 'rejected');
        $this->enroll($student, $this->courseWith($teacher, 'Đã hủy', [['2026-11-21 19:00']]), 'cancelled');

        $sessions = collect($this->week($student)->json('sessions'))->keyBy('subject');

        $this->assertEqualsCanonicalizing(['Đang học', 'Chờ xác nhận'], $sessions->keys()->all());
        $this->assertFalse($sessions['Đang học']['pending']);
        $this->assertTrue($sessions['Chờ xác nhận']['pending']);
    }

    public function test_student_without_enrollments_gets_empty_state_flags(): void
    {
        $res = $this->week($this->makeStudent())->assertOk();

        $this->assertFalse($res->json('has_enrollments'));
        $this->assertSame([], $res->json('sessions'));
        $this->assertNull($res->json('next_session'));
    }

    // ------------------------------------------------------------------ Trạng thái, thời lượng, trùng lịch, buổi tiếp theo

    public function test_display_status_and_estimated_duration(): void
    {
        $student = $this->makeStudent();
        $teacher = $this->makeTeacher();
        $course = $this->courseWith($teacher, 'Sinh 12', [
            ['2026-11-16 19:00', 'completed'],  // đã xong
            ['2026-11-17 08:00', 'scheduled'],  // quá giờ hơn 180 phút, chưa mở live -> hiển thị bỏ lỡ
            ['2026-11-18 09:00', 'scheduled'],  // đang live
            ['2026-11-19 19:00', 'scheduled'],  // chưa diễn ra
            ['2026-11-20 19:00', 'cancelled'],
        ]);
        $this->enroll($student, $course);

        $byNo = $course->sessions->keyBy('session_no');
        $byNo[1]->update(['duration_minutes' => 95]);
        LiveSession::create(['course_session_id' => $byNo[1]->id, 'room_id' => 'r1', 'started_at' => now()->subDays(2), 'ended_at' => now()->subDays(2)->addMinutes(95), 'recording_url' => 'https://rec.test/1.mp4']);
        LiveSession::create(['course_session_id' => $byNo[3]->id, 'room_id' => 'r3', 'started_at' => now()->subHour(), 'ended_at' => null]);

        $s = collect($this->week($student)->json('sessions'))->keyBy('session_no');

        $this->assertSame('completed', $s[1]['status']);
        $this->assertSame(95, $s[1]['minutes']);
        $this->assertFalse($s[1]['duration_estimated']);
        $this->assertTrue($s[1]['has_recording']);
        $this->assertArrayNotHasKey('recording_url', $s[1]);

        $this->assertSame('missed', $s[2]['status']);
        $this->assertSame('live', $s[3]['status']);
        $this->assertSame('upcoming', $s[4]['status']);
        $this->assertSame('cancelled', $s[5]['status']);

        // Thời lượng dự kiến = min_session_minutes (mặc định 120), giờ kết thúc = bắt đầu + 120 phút
        $this->assertSame(CourseSession::minValidMinutes(), $s[4]['minutes']);
        $this->assertTrue($s[4]['duration_estimated']);
        $this->assertSame(Carbon::parse('2026-11-19 19:00', self::TZ)->addMinutes(CourseSession::minValidMinutes())->format('H:i'), $s[4]['end_time']);
    }

    public function test_conflict_flag_only_for_overlapping_sessions_of_different_courses(): void
    {
        $student = $this->makeStudent();
        $teacher = $this->makeTeacher();
        $a = $this->courseWith($teacher, 'Toán A', [['2026-11-19 19:00'], ['2026-11-20 19:00']]);
        $b = $this->courseWith($teacher, 'Lý B', [['2026-11-19 20:00'], ['2026-11-21 19:00']]); // 19:00-21:00 và 20:00-22:00 chồng nhau
        $this->enroll($student, $a);
        $this->enroll($student, $b, 'pending_confirmation');

        $items = collect($this->week($student)->json('sessions'));
        $flag = fn (string $subject, string $day) => $items->first(fn ($i) => $i['subject'] === $subject && $i['day'] === $day)['conflict'];

        $this->assertTrue($flag('Toán A', '2026-11-19'));
        $this->assertTrue($flag('Lý B', '2026-11-19'));
        $this->assertFalse($flag('Toán A', '2026-11-20'));
        $this->assertFalse($flag('Lý B', '2026-11-21'));
    }

    public function test_back_to_back_sessions_are_not_conflicts(): void
    {
        $student = $this->makeStudent();
        $teacher = $this->makeTeacher();
        $this->enroll($student, $this->courseWith($teacher, 'Toán A', [['2026-11-19 17:00']]));   // 17:00-19:00
        $this->enroll($student, $this->courseWith($teacher, 'Lý B', [['2026-11-19 19:00']]));     // 19:00-21:00

        $this->assertSame([false, false], collect($this->week($student)->json('sessions'))->pluck('conflict')->all());
    }

    public function test_next_session_comes_from_active_courses_only(): void
    {
        $student = $this->makeStudent();
        $teacher = $this->makeTeacher();
        $this->enroll($student, $this->courseWith($teacher, 'Chờ', [['2026-11-18 12:00']]), 'pending_confirmation'); // sớm hơn nhưng chưa được xác nhận
        $active = $this->enroll($student, $this->courseWith($teacher, 'Đang học', [['2026-11-18 19:00'], ['2026-12-01 19:00']]));

        $next = $this->week($student)->json('next_session');

        $this->assertSame('Đang học', $next['subject']);
        $this->assertSame('2026-11-18', $next['day']);
        $this->assertSame(route('student.courses.show', $active->id), $next['course_url']);
    }

    // ------------------------------------------------------------------ Hiệu năng

    public function test_query_count_does_not_grow_with_number_of_courses_and_sessions(): void
    {
        $student = $this->makeStudent();
        $teacher = $this->makeTeacher();
        $this->enroll($student, $this->courseWith($teacher, 'Khóa 1', [['2026-11-18 19:00'], ['2026-11-19 19:00']]));

        $this->week($student)->assertOk(); // khởi động (cache cấu hình, v.v.)
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->week($student)->assertOk();
        $small = count(DB::getQueryLog());

        foreach (range(2, 6) as $i) {
            $other = $this->makeTeacher();
            $this->enroll($student, $this->courseWith($other, "Khóa {$i}", [['2026-11-18 20:00'], ['2026-11-19 21:00'], ['2026-11-20 19:00']]));
        }

        DB::flushQueryLog();
        $this->week($student)->assertOk();
        $large = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($small, $large, 'Số truy vấn không được tăng theo số khóa/buổi (N+1)');
    }

    // ------------------------------------------------------------------ R1: API chi tiết khóa + tài liệu

    public function test_enrollment_detail_exposes_display_fields_without_recording_url_in_sessions_summary(): void
    {
        $student = $this->makeStudent();
        $teacher = $this->makeTeacher();
        $course = $this->courseWith($teacher, 'Toán 12', [['2026-11-16 19:00', 'completed'], ['2026-11-19 19:00']]);
        $enrollment = $this->enroll($student, $course);
        $done = $course->sessions->firstWhere('session_no', 1);
        $done->update(['duration_minutes' => 100]);
        LiveSession::create(['course_session_id' => $done->id, 'room_id' => 'r', 'started_at' => now()->subDays(2), 'ended_at' => now()->subDays(2)->addMinutes(100), 'recording_url' => 'https://rec.test/x.mp4']);

        $detail = $this->as($student)->getJson("/api/enrollments/{$enrollment->id}")->assertOk();
        $this->assertStringNotContainsString('rec.test', $detail->getContent()); // học sinh không nhận recording_url ở đây
        $sessions = collect($detail->json('course.sessions'))->keyBy('session_no');

        $this->assertSame('completed', $sessions[1]['display_status']);
        $this->assertTrue($sessions[1]['has_recording']);
        $this->assertFalse($sessions[1]['duration_estimated']);
        $this->assertSame('upcoming', $sessions[2]['display_status']);
        $this->assertTrue($sessions[2]['duration_estimated']);
        $this->assertSame(CourseSession::minValidMinutes(), $sessions[2]['display_minutes']);
        $this->assertNotEmpty($sessions[2]['ends_at']);
    }

    public function test_other_student_cannot_open_enrollment_or_materials(): void
    {
        $teacher = $this->makeTeacher();
        $owner = $this->makeStudent();
        $intruder = $this->makeStudent();
        $enrollment = $this->enroll($owner, $this->courseWith($teacher, 'Toán 12', [['2026-11-19 19:00']]));

        $this->as($intruder)->getJson("/api/enrollments/{$enrollment->id}")->assertForbidden();
        $this->as($intruder)->getJson("/api/enrollments/{$enrollment->id}/materials")->assertForbidden();
    }

    public function test_materials_include_created_at_and_pending_enrollment_gets_no_materials_access(): void
    {
        $student = $this->makeStudent();
        $teacher = $this->makeTeacher();
        $course = $this->courseWith($teacher, 'Toán 12', [['2026-11-19 19:00']]);
        $course->materials()->create(['type' => 'document', 'title' => 'Đề cương', 'file_url' => 'https://example.com/a.pdf', 'downloadable' => true]);

        $active = $this->enroll($student, $course);
        $list = $this->as($student)->getJson("/api/enrollments/{$active->id}/materials")->assertOk()->json();
        $this->assertCount(1, $list);
        $this->assertNotEmpty($list[0]['created_at']);
        $this->assertTrue($list[0]['downloadable']);

        $other = $this->makeStudent();
        $pending = $this->enroll($other, $course, 'pending_confirmation');
        $this->as($other)->getJson("/api/enrollments/{$pending->id}")->assertOk()->assertJsonPath('can_view_materials', false);
    }

    public function test_courses_page_shows_course_session_without_next_session_summary(): void
    {
        $student = $this->makeStudent();
        $teacher = $this->makeTeacher();
        $course = $this->courseWith($teacher, 'Toán 12', [['2026-11-19 19:00']]);
        $course->materials()->create(['type' => 'document', 'title' => 'Đề 1', 'file_url' => 'https://example.com/1.pdf', 'downloadable' => true]);
        $course->materials()->create(['type' => 'document', 'title' => 'Đề 2', 'file_url' => 'https://example.com/2.pdf', 'downloadable' => true]);
        $this->enroll($student, $course);

        $this->actingAs($student)->get('/student/courses')
            ->assertOk()
            ->assertDontSee('id="sched-next"', false)
            ->assertSee('19:00 19/11')
            ->assertSee('2 tài liệu');
    }
}
