<?php

namespace Tests\Feature;

use App\Mail\CourseRejectedMail;
use App\Models\Course;
use App\Models\CourseMaterial;
use App\Models\CourseSession;
use App\Models\Notification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Phần 3 (phía gia sư): menu avatar, modal đăng ký môn dạy, định nghĩa duy nhất của "lịch dạy sắp tới",
 * calendar, tạo khóa nguyên tử (không để lại bản nháp mồ côi), email từ chối khóa, lệnh dọn khóa nháp.
 */
class TeacherPhase3Test extends TestCase
{
    // ------------------------------------------------------------------ R3 / R4: giao diện

    public function test_avatar_menu_has_no_course_register_item_but_other_entry_points_remain(): void
    {
        $t = $this->makeTeacher();
        $html = $this->actingAs($t)->get('/teacher')->assertOk()->getContent();

        $this->assertStringNotContainsString('avatar-dropdown__item" data-open-course-register-modal', $html);
        $this->assertStringContainsString('Xem thông tin cá nhân', $html);
        $this->assertStringContainsString('Đăng xuất', $html);
        // Nút ở hero vẫn mở được modal.
        $this->assertStringContainsString('hero-btn hero-btn--glass" data-open-course-register-modal', $html);
        $this->actingAs($t)->get('/teacher/courses')->assertOk()->assertSee('data-open-course-register-modal', false);
    }

    public function test_student_menu_unchanged_and_has_no_course_register_modal(): void
    {
        $html = $this->actingAs($this->makeStudent())->get('/student')->assertOk()->getContent();

        $this->assertStringContainsString('Xem thông tin cá nhân', $html);
        $this->assertStringNotContainsString('data-open-course-register-modal', $html);
        $this->assertStringNotContainsString('data-course-register-modal', $html);
        $this->assertStringNotContainsString('data-profile-location-update', $html);
    }

    public function test_course_register_modal_has_no_experience_years_but_profile_modal_keeps_it(): void
    {
        $html = $this->actingAs($this->makeTeacher())->get('/teacher')->assertOk()->getContent();

        // Cắt đúng phần form của từng modal (profile-modal được render trước course-register-modal trong layout).
        $registerStart = strpos($html, 'data-course-register-modal');
        $this->assertNotFalse($registerStart);
        $registerModal = substr($html, $registerStart, strpos($html, '</form>', $registerStart) - $registerStart);
        $this->assertStringNotContainsString('experience_years', $registerModal);
        $this->assertStringContainsString('name="max_students"', $registerModal);
        $this->assertStringContainsString('name="num_live_sessions"', $registerModal);

        $profileStart = strpos($html, 'data-profile-modal');
        $this->assertNotFalse($profileStart);
        $profileModal = substr($html, $profileStart, strpos($html, '</form>', $profileStart) - $profileStart);
        $this->assertStringContainsString('name="experience_years"', $profileModal);
        $this->assertStringContainsString('type="button" class="btn btn--secondary btn--sm" data-profile-location-update', $profileModal);
    }

    // ------------------------------------------------------------------ R5: định nghĩa duy nhất "buổi sắp tới"

    public function test_upcoming_only_counts_scheduled_sessions_of_open_courses(): void
    {
        $t = $this->makeTeacher();
        $this->makeCourse($t, 2, ['subject' => 'Đang mở']);
        $this->makeCourse($t, 2, ['subject' => 'Nháp', 'status' => 'draft']);
        $this->makeCourse($t, 2, ['subject' => 'Chờ duyệt', 'status' => 'draft', 'approval_status' => 'pending']);
        $this->makeCourse($t, 2, ['subject' => 'Bị từ chối', 'status' => 'draft', 'approval_status' => 'rejected']);
        $this->makeCourse($t, 2, ['subject' => 'Đã đóng', 'status' => 'closed']);
        $open = $this->makeCourse($t, 3, ['subject' => 'Có buổi hủy']);
        $open->sessions[0]->update(['status' => 'cancelled']);
        $open->sessions[1]->update(['status' => 'missed']);

        $up = $this->as($t)->getJson('/api/teacher/sessions/upcoming')->assertOk();
        $subjects = collect($up->json())->pluck('course.subject')->unique()->sort()->values()->all();
        $this->assertSame(['Có buổi hủy', 'Đang mở'], $subjects);
        $this->assertCount(2 + 1, $up->json()); // 2 buổi "Đang mở" + 1 buổi còn scheduled của "Có buổi hủy"

        $res = $this->actingAs($t)->get('/teacher')->assertOk();
        $this->assertSame(3, $res->viewData('stats')['upcoming_sessions']);
        $this->assertCount(3, $res->viewData('upcomingSessions'));
    }

    public function test_overdue_session_inside_buffer_is_listed_with_label_and_beyond_buffer_is_not(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t, 2, ['subject' => 'Môn Trễ'], 5);
        $buffer = (int) config('giasu.live.missed_buffer_minutes');
        $course->sessions[0]->update(['scheduled_at' => now()->subMinutes(30)]);            // quá giờ, còn trong đệm
        $course->sessions[1]->update(['scheduled_at' => now()->subMinutes($buffer + 20)]);  // quá đệm => không còn "sắp tới"

        $up = $this->as($t)->getJson('/api/teacher/sessions/upcoming')->assertOk();
        $this->assertCount(1, $up->json());
        $this->assertSame('overdue', $up->json('0.state'));
        $this->assertSame('Quá giờ, chưa bắt đầu', $up->json('0.state_label'));

        $this->actingAs($t)->get('/teacher')->assertOk()->assertSee('Quá giờ, chưa bắt đầu');
    }

    public function test_hero_today_count_matches_upcoming_definition(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t, 3, [], 5);
        $course->sessions[0]->update(['scheduled_at' => now()->endOfDay()->subMinute(), 'status' => 'scheduled']); // luôn trong hôm nay (kể cả sát nửa đêm: vẫn trong thời gian đệm)
        $course->sessions[1]->update(['scheduled_at' => now()->startOfDay()->addMinute(), 'status' => 'completed']); // đã xong: không tính "hôm nay"
        // Khóa chưa duyệt có buổi hôm nay: không tính
        $draft = $this->makeCourse($t, 1, ['status' => 'draft'], 5);
        $draft->sessions[0]->update(['scheduled_at' => now()->endOfDay()->subMinute()]);

        $stats = $this->actingAs($t)->get('/teacher')->assertOk()->viewData('stats');
        $this->assertSame(1, $stats['sessions_today']);
        $this->assertSame(
            CourseSession::todayOf($t->teacherProfile->id)->count(),
            $stats['sessions_today']
        );
    }

    public function test_calendar_follows_same_course_rule_and_returns_end_time_and_state(): void
    {
        $me = $this->makeTeacher();
        $open = Course::create(['teacher_id' => $me->teacherProfile->id, 'subject' => 'Môn Mở', 'num_live_sessions' => 2, 'status' => 'published']);
        $open->sessions()->create(['session_no' => 1, 'scheduled_at' => '2026-12-05 19:00:00', 'status' => 'scheduled']);
        $open->sessions()->create(['session_no' => 2, 'scheduled_at' => '2026-12-06 08:00:00', 'status' => 'completed', 'duration_minutes' => 150]);
        $hidden = Course::create(['teacher_id' => $me->teacherProfile->id, 'subject' => 'Môn Chờ Duyệt', 'num_live_sessions' => 1, 'status' => 'draft', 'approval_status' => 'pending']);
        $hidden->sessions()->create(['session_no' => 1, 'scheduled_at' => '2026-12-07 10:00:00', 'status' => 'scheduled']);

        $res = $this->as($me)->getJson('/api/teacher/sessions/calendar?month=2026-12')->assertOk();
        $this->assertSame(['2026-12-05', '2026-12-06'], collect($res->json('sessions'))->pluck('day')->all());

        $planned = CourseSession::minValidMinutes();
        $this->assertSame('19:00', $res->json('sessions.0.time'));
        $this->assertSame(now()->setTime(19, 0)->addMinutes($planned)->format('H:i'), $res->json('sessions.0.end_time'));
        $this->assertTrue($res->json('sessions.0.end_estimated'));
        $this->assertSame('10:30', $res->json('sessions.1.end_time')); // 08:00 + 150 phút thực tế
        $this->assertFalse($res->json('sessions.1.end_estimated'));
        $this->assertSame('completed', $res->json('sessions.1.state'));
        $this->assertSame('scheduled', $res->json('sessions.0.status')); // khóa cũ giữ nguyên
    }

    public function test_calendar_and_upcoming_are_scoped_to_the_logged_in_teacher(): void
    {
        $me = $this->makeTeacher();
        $other = $this->makeTeacher();
        $this->makeCourse($other, 2, ['subject' => 'Của người khác']);

        $this->assertSame([], $this->as($me)->getJson('/api/teacher/sessions/upcoming')->json());
        $month = now()->addDays(7)->format('Y-m');
        $this->assertSame([], $this->as($me)->getJson("/api/teacher/sessions/calendar?month={$month}")->json('sessions'));
    }

    // ------------------------------------------------------------------ R7: tạo khóa nguyên tử

    private function validPayload(array $extra = []): array
    {
        return array_merge([
            'subject' => 'Toán lớp 10',
            'num_live_sessions' => 3,
            'max_students' => 12,
            'first_session_at' => now()->addDays(10)->utc()->toIso8601ZuluString(),
            'description' => 'Mô tả',
            'submit' => 1,
        ], $extra);
    }

    private function assertNothingPersisted(): void
    {
        $this->assertSame(0, Course::count());
        $this->assertSame(0, CourseSession::count());
        $this->assertSame(0, CourseMaterial::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_register_creates_course_sessions_materials_and_submits_for_review_in_one_request(): void
    {
        Storage::fake('local');
        $t = $this->makeTeacher();

        $res = $this->as($t)->post('/api/courses', $this->validPayload([
            'document_file' => UploadedFile::fake()->create('de.pdf', 20, 'application/pdf'),
            'video_url' => 'https://youtu.be/abc123',
        ]), ['Accept' => 'application/json'])->assertCreated();

        $course = Course::findOrFail($res->json('id'));
        $this->assertSame('draft', $course->status);                          // nội bộ: khóa chờ duyệt vẫn là draft + pending
        $this->assertSame(Course::APPROVAL_PENDING, $course->approval_status);
        $this->assertSame('pending_approval', $course->reviewState());
        $this->assertCount(3, $course->sessions);
        $this->assertCount(2, $course->materials);
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->assertTrue(Notification::where('user_id', $this->admin->id)->where('type', 'admin.course_pending')->exists());
    }

    public function test_first_session_time_is_stored_in_app_timezone_not_utc(): void
    {
        Storage::fake('local');
        $t = $this->makeTeacher();
        $local = now()->addDays(10)->setTime(19, 0);

        $res = $this->as($t)->postJson('/api/courses', $this->validPayload(['first_session_at' => $local->copy()->utc()->toIso8601ZuluString()]))->assertCreated();

        $first = Course::findOrFail($res->json('id'))->sessions()->orderBy('session_no')->first();
        $this->assertSame('19:00', $first->scheduled_at->format('H:i'));
    }

    public function test_invalid_input_persists_nothing(): void
    {
        Storage::fake('local');
        $t = $this->makeTeacher();

        // file sai định dạng
        $this->as($t)->post('/api/courses', $this->validPayload(['document_file' => UploadedFile::fake()->create('x.exe', 10)]), ['Accept' => 'application/json'])->assertStatus(422);
        // video sai định dạng
        $this->as($t)->post('/api/courses', $this->validPayload(['video_file' => UploadedFile::fake()->create('x.pdf', 10)]), ['Accept' => 'application/json'])->assertStatus(422);
        // link video sai
        $this->as($t)->postJson('/api/courses', $this->validPayload(['video_url' => 'not-a-url']))->assertStatus(422);
        // giờ buổi đầu đã qua
        $this->as($t)->postJson('/api/courses', $this->validPayload(['first_session_at' => now()->subDay()->toIso8601String()]))->assertStatus(422);

        $this->assertNothingPersisted();
    }

    public function test_failure_after_course_is_created_rolls_back_everything_and_deletes_files(): void
    {
        Storage::fake('local');
        $t = $this->makeTeacher();
        // Tài liệu lưu xong (file đã ghi), bản ghi video lỗi => phải rollback khóa + buổi + tài liệu và xóa file.
        $calls = 0;
        CourseMaterial::creating(function () use (&$calls) {
            if (++$calls === 2) {
                throw new \RuntimeException('boom');
            }
        });

        $this->as($t)->post('/api/courses', $this->validPayload([
            'document_file' => UploadedFile::fake()->create('de.pdf', 20, 'application/pdf'),
            'video_file' => UploadedFile::fake()->create('v.mp4', 20, 'video/mp4'),
        ]), ['Accept' => 'application/json'])->assertStatus(500);

        $this->assertNothingPersisted();
    }

    public function test_double_submit_is_blocked_by_user_lock(): void
    {
        $t = $this->makeTeacher();
        $lock = Cache::lock('course-create:'.$t->id, 20);
        $this->assertTrue($lock->get());

        $this->as($t)->postJson('/api/courses', $this->validPayload())->assertStatus(429);
        $this->assertSame(0, Course::count());

        $lock->release();
        $this->as($t)->postJson('/api/courses', $this->validPayload())->assertCreated();
        $this->assertSame(1, Course::count());
    }

    public function test_legacy_json_contract_still_creates_a_plain_draft(): void
    {
        $t = $this->makeTeacher();
        $res = $this->as($t)->postJson('/api/courses', $this->validPayload(['submit' => null]))->assertCreated();
        $course = Course::findOrFail($res->json('id'));

        $this->assertSame('draft', $course->status);
        $this->assertSame(Course::APPROVAL_NONE, $course->approval_status);
        $this->as($t)->postJson("/api/courses/{$course->id}/publish")->assertOk(); // gửi duyệt riêng vẫn chạy
        $this->assertSame(Course::APPROVAL_PENDING, $course->fresh()->approval_status);
    }

    public function test_admin_approval_flow_still_works_for_a_course_registered_in_one_step(): void
    {
        $t = $this->makeTeacher();
        $id = $this->as($t)->postJson('/api/courses', $this->validPayload())->assertCreated()->json('id');

        $this->as($this->admin)->postJson("/api/admin/courses/{$id}/approve")->assertOk();
        $c = Course::findOrFail($id);
        $this->assertSame('published', $c->status);
        $this->assertSame(Course::APPROVAL_APPROVED, $c->approval_status);
    }

    // ------------------------------------------------------------------ Chỉ hiện "chờ duyệt" và "đang mở"; từ chối báo qua email

    public function test_teacher_course_list_shows_only_pending_and_open_courses(): void
    {
        $t = $this->makeTeacher();
        $this->makeCourse($t, 1, ['subject' => 'Khóa đang mở']);
        $this->makeCourse($t, 1, ['subject' => 'Khóa chờ duyệt', 'status' => 'draft', 'approval_status' => 'pending']);
        $this->makeCourse($t, 1, ['subject' => 'Khóa nháp mồ côi', 'status' => 'draft']);
        $this->makeCourse($t, 1, ['subject' => 'Khóa bị từ chối', 'status' => 'draft', 'approval_status' => 'rejected']);

        $this->actingAs($t)->get('/teacher/courses')->assertOk()
            ->assertSee('Khóa đang mở')->assertSee('Khóa chờ duyệt')
            ->assertSee('Lớp của tôi')
            ->assertSee('tc-course-card', false)->assertDontSee('teacher-course-card', false)
            ->assertDontSee('Khóa nháp mồ côi')->assertDontSee('Khóa bị từ chối')->assertDontSee('Bản nháp');
    }

    public function test_teacher_course_management_page_renders_real_course_progress_and_pending_enrollment(): void
    {
        $teacher = $this->makeTeacher();
        $course = $this->makeCourse($teacher, 3, ['subject' => 'Toán nâng cao', 'max_students' => 8]);
        $active = $this->enrollActive($this->makeStudent(['full_name' => 'Học viên đang học']), $course);
        $pending = $this->registerAs($this->makeStudent(['full_name' => 'Học viên chờ duyệt']), $course);
        $course->sessions[0]->update(['status' => 'completed']);

        $html = $this->actingAs($teacher)->get('/teacher/courses')->assertOk()
            ->assertSee('data-course-filter="published"', false)
            ->assertSee('data-course-search', false)
            ->assertSee('data-pending-overview', false)
            ->assertSee('data-course-enrollment-action="confirm"', false)
            ->assertSee('data-course-enrollment-action="reject"', false)
            ->assertSee('Học viên đang học')
            ->assertSee('Học viên chờ duyệt')
            ->assertSee($pending->id)
            ->getContent();

        $this->assertSame('active', $active->fresh()->status);
        $this->assertSame('pending_confirmation', $pending->fresh()->status);
        $this->assertStringContainsString('aria-valuenow="33"', $html);
    }

    public function test_rejecting_a_course_sends_email_with_reason_to_the_teacher(): void
    {
        Mail::fake();
        $t = $this->makeTeacher(userAttrs: ['email' => 'gv@example.com']);
        $course = $this->makeCourse($t, 1, ['subject' => 'Khóa X', 'status' => 'draft', 'approval_status' => 'pending']);

        $this->as($this->admin)->postJson("/api/admin/courses/{$course->id}/reject", ['reason' => 'Nội dung chưa rõ ràng'])->assertOk();

        Mail::assertSent(CourseRejectedMail::class, fn (CourseRejectedMail $m) => $m->hasTo('gv@example.com') && $m->reason === 'Nội dung chưa rõ ràng');
        $this->assertTrue(Notification::where('user_id', $t->id)->where('type', 'teacher.course_rejected')->exists());
    }

    // ------------------------------------------------------------------ Lệnh dọn khóa nháp mồ côi

    public function test_purge_command_lists_by_default_and_only_deletes_orphan_drafts_with_force(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $t = $this->makeTeacher();
        $orphan = $this->makeCourse($t, 2, ['subject' => 'Mồ côi', 'status' => 'draft']);
        $orphan->materials()->create(['type' => 'document', 'file_path' => 'courses/x/a.pdf', 'original_name' => 'a.pdf']);
        Storage::disk('local')->put('courses/x/a.pdf', 'x');
        $pending = $this->makeCourse($t, 1, ['subject' => 'Chờ duyệt', 'status' => 'draft', 'approval_status' => 'pending']);
        $rejected = $this->makeCourse($t, 1, ['subject' => 'Từ chối', 'status' => 'draft', 'approval_status' => 'rejected']);
        $open = $this->makeCourse($t, 1, ['subject' => 'Đang mở']);
        $withStudent = $this->makeCourse($t, 1, ['subject' => 'Nháp có học viên', 'status' => 'draft']);
        $this->enrollActive($this->makeStudent(), $withStudent);

        $this->artisan('courses:purge-orphan-drafts')->assertSuccessful();
        $this->assertSame(5, Course::count()); // chỉ liệt kê

        $this->artisan('courses:purge-orphan-drafts', ['--force' => true, '--yes' => true])->assertSuccessful();
        $this->assertNull(Course::find($orphan->id));
        $this->assertSame(0, CourseSession::where('course_id', $orphan->id)->count());
        $this->assertSame(0, CourseMaterial::where('course_id', $orphan->id)->count());
        Storage::disk('local')->assertMissing('courses/x/a.pdf');
        foreach ([$pending, $rejected, $open, $withStudent] as $keep) {
            $this->assertNotNull(Course::find($keep->id));
        }
    }
}
