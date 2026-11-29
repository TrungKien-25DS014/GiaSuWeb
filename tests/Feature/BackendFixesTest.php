<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\CourseMaterial;
use App\Models\CourseSession;
use App\Models\LiveSession;
use App\Models\Notification;
use App\Models\Post;
use App\Models\SiteBanner;
use App\Models\StudentAchievement;
use App\Models\TeacherDocument;
use App\Models\User;
use App\Services\GeminiOcrService;
use App\Services\PublicContentService;
use App\Services\UserAdminService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Hồi quy cho các lỗi backend đã sửa (xem BAO_CAO_SUA_LOI.md). Mỗi test gắn với 1 bug.
 */
class BackendFixesTest extends TestCase
{
    // ------------------------------------------------------------ BUG-01: route banner của admin

    public function test_admin_banner_routes_exist_and_are_admin_only(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin)->get('/admin/banners')->assertOk()->assertSee('Quản lý banner');

        $file = UploadedFile::fake()->image('b.jpg', 1200, 400);
        $this->actingAs($this->admin)->post('/admin/banners/tutor_list', ['image' => $file])->assertSessionHasNoErrors();
        $this->assertNotNull(SiteBanner::forSlot('tutor_list'));

        $this->actingAs($this->admin)->post('/admin/banners/khong_ton_tai', ['image' => UploadedFile::fake()->image('b.jpg', 1200, 400)])->assertNotFound();

        $this->actingAs($this->admin)->delete('/admin/banners/tutor_list')->assertRedirect();
        $this->assertNull(SiteBanner::forSlot('tutor_list'));
    }

    public function test_banner_routes_reject_students_and_guests(): void
    {
        $student = $this->makeStudent();

        // Web: sai vai trò -> RoleMiddleware đưa về trang của vai trò đó (không được vào trang admin, không đổi dữ liệu).
        $this->actingAs($student)->get('/admin/banners')->assertRedirect(route('student.dashboard'));
        $this->actingAs($student)->post('/admin/banners/tutor_list', [])->assertRedirect(route('student.dashboard'));
        $this->actingAs($student)->delete('/admin/banners/tutor_list')->assertRedirect(route('student.dashboard'));
        $this->assertNull(SiteBanner::forSlot('tutor_list'));

        $this->asGuest()->get('/admin/banners')->assertRedirect(route('login'));
    }

    // ------------------------------------------------------------ BUG-15: migration đặt sai chỗ

    public function test_no_migration_file_lives_outside_database_migrations(): void
    {
        $this->assertSame([], glob(app_path('Services/*_create_*_table.php')));
        $this->assertFileExists(database_path('migrations/2026_10_13_000001_create_site_banners_table.php'));
    }

    // ------------------------------------------------------------ BUG-16 / BUG-05: khóa scheduler

    public function test_scheduler_overlap_locks_expire_instead_of_lasting_24h(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($e) => str_contains((string) $e->command, 'schedule:'));

        $this->assertGreaterThanOrEqual(5, $events->count());
        foreach ($events as $e) {
            $this->assertTrue($e->withoutOverlapping, $e->command.' phải chống chạy chồng');
            $this->assertLessThan(24 * 60, $e->expiresAt, $e->command.' khóa không được giữ mặc định 24h');
        }
    }

    // ------------------------------------------------------------ BUG-03/04: LiveKit lỗi mạng + kết thúc buổi live

    protected function startedLive(): array
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $this->enrollActive($this->makeStudent(), $course);
        $s = $course->sessions->first();

        $this->travelTo($s->scheduled_at->copy()->subMinutes(5));
        $this->as($t)->postJson("/api/course-sessions/{$s->id}/start-live")->assertOk();

        return [$t, $s];
    }

    public function test_end_live_still_finalizes_when_livekit_is_unreachable(): void
    {
        config(['services.livekit.host' => 'https://lk.invalid', 'services.livekit.api_key' => 'k', 'services.livekit.api_secret' => 's']);
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));

        [$t, $s] = $this->startedLive();
        $this->travelTo($s->scheduled_at->copy()->addMinutes(125));

        $this->as($t)->postJson("/api/course-sessions/{$s->id}/end-live")->assertOk();

        $this->assertSame('completed', $s->fresh()->status);
        $this->assertNotNull($s->liveSession()->first()->ended_at);
    }

    public function test_second_end_live_is_rejected_and_does_not_double_count(): void
    {
        [$t, $s] = $this->startedLive();
        $this->travelTo($s->scheduled_at->copy()->addMinutes(10)); // thiếu thời lượng => missed

        $this->as($t)->postJson("/api/course-sessions/{$s->id}/end-live")->assertOk();
        $this->as($t)->postJson("/api/course-sessions/{$s->id}/end-live")->assertStatus(409);

        $this->assertSame(1, $s->course->enrollments()->first()->missed_session_count);
    }

    public function test_scheduler_recovers_session_stuck_after_live_ended(): void
    {
        [$t, $s] = $this->startedLive();
        $s = $s->fresh();

        // Mô phỏng tiến trình chết giữa chừng: live đã kết thúc đủ giờ nhưng buổi vẫn 'scheduled'.
        $s->update(['duration_minutes' => 130]);
        LiveSession::where('course_session_id', $s->id)->update(['ended_at' => now()]);
        $this->travelTo($s->scheduled_at->copy()->addHours(4));

        $this->artisan('schedule:detect-missed-sessions')->assertSuccessful();

        $this->assertSame('completed', $s->fresh()->status, 'Phải chốt theo thời lượng thật, không đánh missed oan');
    }

    public function test_detect_missed_closes_every_forgotten_live_session(): void
    {
        [$t, $s] = $this->startedLive();
        $this->travelTo($s->scheduled_at->copy()->addMinutes(config('giasu.live.auto_close_minutes') + 30));

        $this->artisan('schedule:detect-missed-sessions')->assertSuccessful();

        $this->assertNotNull($s->liveSession()->first()->ended_at);
        $this->assertNotSame('scheduled', $s->fresh()->status);
    }

    public function test_upcoming_reminder_is_sent_once_even_if_run_twice(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $this->enrollActive($this->makeStudent(), $course);
        $s = $course->sessions->first();
        $this->travelTo($s->scheduled_at->copy()->subMinutes(12)); // đã vào cửa sổ 15 phút

        $this->artisan('schedule:notify-upcoming-live')->assertSuccessful();
        $count = Notification::whereIn('type', ['teacher.live_upcoming', 'student.live_upcoming'])->count();
        $this->assertSame(2, $count);

        $this->artisan('schedule:notify-upcoming-live')->assertSuccessful();
        $this->assertSame($count, Notification::whereIn('type', ['teacher.live_upcoming', 'student.live_upcoming'])->count());
        $this->assertNotNull($s->fresh()->reminder_sent_at);
    }

    public function test_livekit_wss_host_is_converted_for_server_calls(): void
    {
        config(['services.livekit.host' => 'wss://demo.livekit.cloud', 'services.livekit.api_key' => 'k', 'services.livekit.api_secret' => 's']);
        Http::fake(['*' => Http::response(['name' => 'r'], 200)]);

        app(\App\Services\LiveKitService::class)->createRoom('room-1');

        Http::assertSent(fn ($req) => str_starts_with($req->url(), 'https://demo.livekit.cloud/twirp/livekit.RoomService/CreateRoom'));
    }

    // ------------------------------------------------------------ BUG-02: đăng ký gia sư nguyên tử

    public function test_teacher_registration_creates_profile_and_notifies_admin_on_web(): void
    {
        $this->post('/register', [
            'full_name' => 'Gia Sư Mới', 'email' => 'GiaSu.Moi@Example.com', 'password' => 'matkhau123', 'password_confirmation' => 'matkhau123',
            'role' => 'teacher', 'terms' => '1',
        ] + $this->teacherRegistrationFields())->assertRedirect();

        $user = User::where('email', 'giasu.moi@example.com')->firstOrFail();
        $this->assertSame('pending', $user->teacherProfile->review_status);
        $this->assertTrue(Notification::where('user_id', $this->admin->id)->where('type', 'admin.teacher_pending')->exists());
    }

    // ------------------------------------------------------------ BUG-06/07: thao tác file

    public function test_deleting_material_removes_row_and_file(): void
    {
        Storage::fake('local');
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);

        $id = $this->as($t)->postJson("/api/courses/{$course->id}/materials", [
            'type' => 'document', 'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
        ])->assertCreated()->json('id');

        $path = CourseMaterial::findOrFail($id)->file_path;
        Storage::disk('local')->assertExists($path);

        $this->as($t)->deleteJson("/api/courses/{$course->id}/materials/{$id}")->assertOk();
        Storage::disk('local')->assertMissing($path);
        $this->assertNull(CourseMaterial::find($id));
    }

    public function test_material_link_only_accepts_http_and_https(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);

        $this->as($t)->postJson("/api/courses/{$course->id}/materials", ['type' => 'video', 'file_url' => 'ftp://x.test/a.mp4'])->assertStatus(422);
        $this->as($t)->postJson("/api/courses/{$course->id}/materials", ['type' => 'video', 'file_url' => 'https://youtu.be/abc'])->assertCreated();
    }

    public function test_replacing_course_thumbnail_removes_the_old_file(): void
    {
        Storage::fake('public');
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);

        $this->as($t)->postJson("/api/courses/{$course->id}/thumbnail", ['file' => UploadedFile::fake()->image('1.jpg')])->assertOk();
        $this->as($t)->postJson("/api/courses/{$course->id}/thumbnail", ['file' => UploadedFile::fake()->image('2.jpg')])->assertOk();

        $this->assertCount(1, Storage::disk('public')->allFiles("courses/{$course->id}/thumbnail"));
    }

    public function test_admin_delete_user_removes_private_files_after_commit(): void
    {
        Storage::fake('local');
        $t = $this->makeTeacher();
        Storage::disk('local')->put('teacher-documents/x/cccd.pdf', 'x');
        TeacherDocument::create(['teacher_id' => $t->teacherProfile->id, 'type' => 'id_card', 'original_name' => 'cccd.pdf', 'path' => 'teacher-documents/x/cccd.pdf', 'mime_type' => 'application/pdf', 'size' => 1]);

        app(UserAdminService::class)->delete($t);

        $this->assertNull(User::find($t->id));
        Storage::disk('local')->assertMissing('teacher-documents/x/cccd.pdf');
    }

    // ------------------------------------------------------------ BUG-11: OCR

    public function test_ocr_sends_key_in_header_and_normalizes_fenced_json(): void
    {
        config(['services.gemini.api_key' => 'SECRET-KEY', 'services.gemini.model' => 'gemini-test']);
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => "```json\n{\"topic\":\"IELTS\",\"score\":\"7.5\"}\n```"]]]]]], 200)]);

        $file = tempnam(sys_get_temp_dir(), 'ocr');
        file_put_contents($file, 'img');

        $out = app(GeminiOcrService::class)->extractCertificateInfo($file, 'image/png');

        $this->assertSame('IELTS', json_decode($out, true)['topic']);
        Http::assertSent(fn ($r) => ! str_contains($r->url(), 'SECRET-KEY') && $r->hasHeader('x-goog-api-key', 'SECRET-KEY'));
    }

    public function test_ocr_returns_null_for_non_json_answer(): void
    {
        config(['services.gemini.api_key' => 'k']);
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'Xin lỗi, tôi không đọc được']]]]]], 200)]);
        $file = tempnam(sys_get_temp_dir(), 'ocr');
        file_put_contents($file, 'img');

        $this->assertNull(app(GeminiOcrService::class)->extractCertificateInfo($file, 'image/png'));
    }

    // ------------------------------------------------------------ BUG-12: nạp bình luận

    public function test_community_page_loads_a_capped_number_of_latest_comments_in_order(): void
    {
        $author = $this->makeStudent();
        $post = Post::create(['author_id' => $author->id, 'content' => 'Bài có nhiều bình luận', 'status' => 'approved']);
        foreach (range(1, 55) as $i) {
            Comment::create(['post_id' => $post->id, 'author_id' => $author->id, 'content' => "c{$i}"])
                ->forceFill(['created_at' => now()->subMinutes(60 - $i)])->save();
        }

        $page = app(PublicContentService::class)->approvedPosts(10);
        $loaded = $page->first();

        $this->assertSame(55, $loaded->comments_count);
        $this->assertCount(PublicContentService::COMMENTS_PER_POST, $loaded->comments);
        $this->assertSame('c55', $loaded->comments->last()->content, 'Giữ bình luận mới nhất');
        $this->assertSame('c6', $loaded->comments->first()->content, 'Thứ tự cũ -> mới như trước');
    }

    // ------------------------------------------------------------ BUG-13: duyệt thành tích

    public function test_approving_twice_does_not_resend_notification_or_reset_review_time(): void
    {
        $student = $this->makeStudent();
        $a = StudentAchievement::create(['student_id' => $student->id, 'level' => 'Khác', 'description' => str_repeat('a', 40), 'status' => 'pending']);

        $this->as($this->admin)->postJson("/api/admin/achievements/{$a->id}/approve")->assertOk();
        $firstReview = $a->fresh()->reviewed_at;
        $this->travel(2)->hours();
        $this->as($this->admin)->postJson("/api/admin/achievements/{$a->id}/approve")->assertOk();

        $this->assertEquals($firstReview, $a->fresh()->reviewed_at);
        $this->assertSame(1, Notification::where('user_id', $student->id)->where('type', 'student.achievement_approved')->count());
    }

    // ------------------------------------------------------------ BUG-14: validation

    public function test_achievement_evidence_url_only_accepts_http_and_https(): void
    {
        $student = $this->makeStudent();
        $base = ['level' => 'Khác', 'description' => str_repeat('x', 40)];

        $this->as($student)->postJson('/api/achievements', $base + ['evidence_url' => 'ftp://x.test/a'])->assertStatus(422);
        $this->as($student)->postJson('/api/achievements', $base + ['evidence_url' => 'https://x.test/a'])->assertCreated();
    }

    // ------------------------------------------------------------ BUG-09: thiếu cấu hình LiveKit -> 503

    public function test_start_live_returns_503_and_does_not_open_session_when_livekit_unconfigured(): void
    {
        config(['services.livekit.host' => null, 'services.livekit.api_key' => null, 'services.livekit.api_secret' => null]);

        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $s = $course->sessions->first();
        $this->travelTo($s->scheduled_at->copy()->subMinutes(5));

        $this->as($t)->postJson("/api/course-sessions/{$s->id}/start-live")->assertStatus(503);
        $this->assertNull($s->liveSession()->first(), 'Không được mở phiên live khi chưa cấu hình LiveKit');
    }

    // ------------------------------------------------------------ BUG-10: không N+1 khi tính khóa gia sư

    public function test_monthly_suspension_uses_one_grouped_query_and_suspends_low_rated_only(): void
    {
        $month = now()->subMonth()->format('Y-m');
        $low = $this->makeTeacher();
        $ok = $this->makeTeacher();
        foreach ([[$low, 1], [$ok, 5]] as [$teacher, $stars]) {
            $e = $this->enrollActive($this->makeStudent(), $this->makeCourse($teacher));
            \App\Models\TeacherRating::create(['teacher_id' => $teacher->teacherProfile->id, 'enrollment_id' => $e->id, 'stars' => $stars, 'month_key' => $month]);
        }

        \DB::enableQueryLog();
        $n = app(\App\Services\RatingService::class)->calculateSuspensionsForMonth($month);
        $avgQueries = collect(\DB::getQueryLog())->filter(fn ($q) => str_contains(strtolower($q['query']), 'avg('))->count();
        \DB::disableQueryLog();

        $this->assertSame(1, $n);
        $this->assertSame(1, $avgQueries, 'Chỉ 1 câu AVG GROUP BY cho mọi gia sư');
        $this->assertSame('suspended', $low->fresh()->status);
        $this->assertSame('active', $ok->fresh()->status);
    }

    // ------------------------------------------------------------ BUG-11: OCR sau response

    public function test_certificate_upload_does_not_wait_for_ocr_and_fills_it_afterwards(): void
    {
        Storage::fake('local');
        config(['services.gemini.api_key' => 'k']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '{"topic":"TOEIC","score":"800"}']]]]]], 200)]);
        $t = $this->makeTeacher();

        $id = $this->as($t)->postJson('/api/teacher/documents', [
            'type' => 'certificate', 'file' => UploadedFile::fake()->image('c.png', 200, 200),
        ])->assertCreated()->json('id');

        // Trong test, afterResponse chạy ngay khi request kết thúc -> ocr_text đã được điền.
        $this->assertStringContainsString('TOEIC', (string) TeacherDocument::findOrFail($id)->ocr_text);
        $this->assertTrue(Notification::where('user_id', $this->admin->id)->where('type', 'admin.certificate_pending')->exists());
    }

    // ------------------------------------------------------------ BUG-13: API thành tích đồng bộ với web

    public function test_api_achievement_validates_level_accepts_private_image_and_notifies_admin(): void
    {
        Storage::fake('local');
        $student = $this->makeStudent();
        $base = ['description' => str_repeat('x', 40)];

        $this->as($student)->postJson('/api/achievements', $base + ['level' => 'Loại tự chế'])->assertStatus(422)->assertJsonValidationErrors('level');

        $res = $this->as($student)->post('/api/achievements', $base + ['level' => 'Khác', 'evidence_image' => UploadedFile::fake()->image('e.jpg')], ['Accept' => 'application/json'])
            ->assertCreated();
        $this->assertTrue($res->json('has_evidence_image'));
        $this->assertArrayNotHasKey('evidence_image_path', $res->json());
        $this->assertCount(1, Storage::disk('local')->allFiles('achievement-evidence'));
        $this->assertTrue(Notification::where('user_id', $this->admin->id)->where('type', 'admin.achievement_pending')->exists());
    }

    // ------------------------------------------------------------ BUG-14: validate subject / live_now

    public function test_teacher_locations_validates_subject_and_live_now(): void
    {
        $this->getJson('/api/teacher-locations?live_now=banana')->assertStatus(422);
        $this->getJson('/api/teacher-locations?subject[]=x')->assertStatus(422);
        $this->getJson('/api/teacher-locations?subject=Toán&live_now=1')->assertOk();
    }

    // ------------------------------------------------------------ UNV-09: upcoming() không N+1

    public function test_upcoming_sessions_count_active_students_with_single_query(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t, 4, [], 1);
        $this->enrollActive($this->makeStudent(), $course);
        $this->enrollActive($this->makeStudent(), $course);

        \DB::enableQueryLog();
        $res = $this->as($t)->getJson('/api/teacher/sessions/upcoming')->assertOk();
        $counts = collect(\DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "enrollments"') && str_contains(strtolower($q['query']), 'count('))->count();
        \DB::disableQueryLog();

        $this->assertSame(2, $res->json('0.active_students'));
        $this->assertLessThanOrEqual(1, $counts);
    }
}
