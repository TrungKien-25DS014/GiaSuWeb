<?php

namespace Tests\Feature;

use App\Models\SystemConfig;
use App\Models\TeacherSuspension;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AdminTest extends TestCase
{
    public function test_admin_dashboard_monitor_and_users_share_the_admin_shell_navigation(): void
    {
        $routes = [
            'admin.dashboard',
            'admin.monitor',
            'admin.users',
            'admin.approvals',
            'admin.achievements',
            'admin.community',
            'admin.config',
        ];

        foreach ([route('admin.dashboard'), route('admin.monitor'), route('admin.users'), route('admin.approvals')] as $path) {
            $html = $this->actingAs($this->admin)->get($path)->assertOk()->getContent();
            $this->assertStringContainsString('sidebar-nav', $html);
            $this->assertStringContainsString('admin-page-shell.css', $html);
            foreach ($routes as $route) {
                $this->assertStringContainsString('href="'.route($route).'"', $html, "Missing {$route} from {$path}");
            }
        }

        $dashboard = $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->getContent();
        foreach (['id="pending-grid"', 'id="summary-grid"', 'id="user-chart"', 'id="featured-teachers"', 'id="performance-list"'] as $id) {
            $this->assertStringContainsString($id, $dashboard);
        }
    }

    public function test_config_lists_only_non_payment_defaults(): void
    {
        $res = $this->as($this->admin)->getJson('/api/admin/config')->assertOk();

        $keys = collect($res->json('configs'))->pluck('key')->all();
        $this->assertContains('abandon_threshold', $keys);
        $this->assertNotContains('teacher_registration_fee', $keys);
        $this->assertNotContains('min_withdraw_amount', $keys);
    }

    public function test_config_update_validates_whitelist_and_ranges(): void
    {
        $this->as($this->admin)->putJson('/api/admin/config', ['configs' => ['abandon_threshold' => 5, 'min_session_minutes' => 90]])
            ->assertOk();
        $this->assertSame('5', SystemConfig::getValue('abandon_threshold'));
        $this->assertSame('90', SystemConfig::getValue('min_session_minutes'));

        // Key ngoài whitelist (kể cả các tham số tài chính cũ) bị từ chối
        foreach (['abandon_penalty', 'revenue_split', 'min_withdraw_amount', 'teacher_registration_fee'] as $removed) {
            $this->as($this->admin)->putJson('/api/admin/config', ['configs' => [$removed => 5]])->assertStatus(422);
        }
        $this->as($this->admin)->putJson('/api/admin/config', ['configs' => ['abandon_threshold' => 'abc']])->assertStatus(422);
        $this->as($this->admin)->putJson('/api/admin/config', ['configs' => ['abandon_threshold' => -1]])->assertStatus(422);
        $this->as($this->admin)->putJson('/api/admin/config', ['configs' => ['min_session_minutes' => 5]])->assertStatus(422);
        $this->as($this->admin)->putJson('/api/admin/config', [])->assertStatus(422);
        $this->as($this->admin)->putJson('/api/admin/config', ['configs' => ['suspension_min_days' => 100, 'suspension_max_days' => 50]])->assertStatus(422);

        // Dạng 1 key / 1 value cũng được chấp nhận
        $this->as($this->admin)->putJson('/api/admin/config', ['key' => 'material_access_grace_months', 'value' => 4])->assertOk();
        $this->assertSame('4', SystemConfig::getValue('material_access_grace_months'));

        $this->as($this->makeTeacher())->putJson('/api/admin/config', ['configs' => ['abandon_threshold' => 9]])->assertStatus(403);
    }

    public function test_config_changes_actually_drive_business_rules(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t, 4);
        $this->enrollActive($this->makeStudent(), $course);

        // Hạ ngưỡng nghỉ ngang xuống 1: bỏ lỡ 2 buổi là khóa bị nghỉ ngang
        $this->as($this->admin)->putJson('/api/admin/config', ['configs' => ['abandon_threshold' => 1]])->assertOk();
        foreach ([0, 1] as $i) {
            $this->travelTo($course->sessions[$i]->scheduled_at->copy()->addHours(4));
            $this->artisan('schedule:detect-missed-sessions');
        }
        $this->assertNotNull($course->fresh()->abandoned_at);
    }

    public function test_public_config_endpoint(): void
    {
        $this->getJson('/api/config/public')->assertOk()
            ->assertJsonPath('abandon_threshold', 3)
            ->assertJsonMissingPath('teacher_registration_fee')
            ->assertJsonMissingPath('revenue_split_percent');
        $this->getJson('/api/health')->assertOk()->assertJsonPath('status', 'ok');
    }

    public function test_teacher_approval_flow_with_documents(): void
    {
        Storage::fake('local');
        $email = 'pending-review@example.com';
        $this->post('/register', [
            'full_name' => 'Gia sư mới', 'email' => $email, 'role' => 'teacher', 'terms' => '1',
            'password' => 'Password@123', 'password_confirmation' => 'Password@123',
        ] + $this->teacherRegistrationFields())->assertRedirect(route('login'));
        $teacher = User::where('email', $email)->firstOrFail();
        $doc = $teacher->teacherProfile->documents()->firstOrFail();
        $this->assertGuest();
        $this->as($teacher)->getJson('/api/teacher/documents')->assertForbidden();

        $list = $this->as($this->admin)->getJson('/api/admin/teacher-approvals')->assertOk();
        $this->assertSame(1, $list->json('total'));
        $this->assertSame($teacher->email, $list->json('data.0.user.email'));  // admin được thấy liên hệ
        $this->assertNull($list->json('data.0.bank_account'));

        // Admin mở giấy tờ bằng URL ký; người lạ / khách thì không
        $adminUrl = $list->json('data.0.documents.0.url');
        $this->asGuest()->get($adminUrl)->assertOk();
        $strangerUrl = URL::temporarySignedRoute('teacher-documents.file', now()->addMinutes(5), ['document' => $doc->id, 'u' => $this->makeStudent()->id]);
        $this->get($strangerUrl)->assertStatus(403);

        $pid = $teacher->teacherProfile->id;
        $this->as($this->admin)->postJson("/api/admin/teacher-approvals/{$pid}/reject", ['note' => 'Thiếu bằng cấp'])->assertOk()
            ->assertJsonPath('review_status', 'rejected');
        $this->as($this->admin)->getJson('/api/admin/teacher-approvals?status=rejected')->assertJsonPath('total', 1);

        $this->as($this->admin)->postJson("/api/admin/teacher-approvals/{$pid}/approve")->assertOk();
        $this->as($this->admin)->postJson("/api/admin/teacher-approvals/{$pid}/approve")->assertStatus(409);
        $this->as($this->admin)->getJson('/api/admin/teacher-approvals?status=bogus')->assertStatus(422);

        $this->as($teacher->fresh())->postJson('/api/teacher/documents', ['type' => 'degree', 'file' => UploadedFile::fake()->create('virus.exe', 10)])->assertStatus(422);
        $this->getJson('/api/teacher/documents')->assertJsonCount(1);
        $this->as($this->makeTeacher())->deleteJson("/api/teacher/documents/{$doc->id}")->assertStatus(403);
        $this->as($teacher->fresh())->deleteJson("/api/teacher/documents/{$doc->id}")->assertOk();
    }

    public function test_teacher_profile_endpoint_returns_can_teach_and_no_payment_fields(): void
    {
        $t = $this->makeTeacher();

        $this->as($t)->getJson('/api/teacher/profile')->assertOk()
            ->assertJsonPath('can_teach', true)
            ->assertJsonMissingPath('bank_account')->assertJsonMissingPath('fee_required');

        $this->as($t)->getJson('/api/auth/me')->assertOk()->assertJsonMissingPath('teacher_profile.bank_account');
    }

    public function test_user_management_and_status_changes(): void
    {
        $student = $this->makeStudent(['full_name' => 'Nguyễn Tìm Thấy', 'email' => 'findme@example.com']);
        $this->makeStudent();
        $teacher = $this->makeTeacher();
        $token = $student->createToken('x');

        $this->as($this->admin)->getJson('/api/admin/users?q=Tìm Thấy')->assertJsonPath('total', 1)->assertJsonPath('data.0.email', 'findme@example.com');
        $this->as($this->admin)->getJson('/api/admin/users?role=teacher')->assertJsonPath('total', 1);
        $this->as($this->admin)->getJson("/api/admin/users/{$student->id}")->assertOk()->assertJsonPath('email', 'findme@example.com');

        $this->as($this->admin)->patchJson("/api/admin/users/{$student->id}/status", ['status' => 'banned', 'reason' => 'Vi phạm quy định cộng đồng'])->assertOk()->assertJsonPath('status', 'banned');
        $this->assertSame(0, $student->tokens()->count(), 'Cấm tài khoản phải thu hồi token ngay');
        $this->as($student->fresh())->getJson('/api/auth/me')->assertStatus(403);

        // Không được tự khóa mình / khóa admin
        $this->as($this->admin)->patchJson("/api/admin/users/{$this->admin->id}/status", ['status' => 'banned'])->assertStatus(422);
        $other = User::factory()->admin()->create();
        $this->as($this->admin)->patchJson("/api/admin/users/{$other->id}/status", ['status' => 'banned'])->assertStatus(403);
        $this->as($this->admin)->patchJson("/api/admin/users/{$student->id}/status", ['status' => 'zzz'])->assertStatus(422);

        // Mở khóa thủ công gia sư đang bị khóa rating => đóng đợt khóa
        $teacher->update(['status' => 'suspended']);
        TeacherSuspension::create(['teacher_id' => $teacher->teacherProfile->id, 'month_key' => '2026-01', 'avg_rating' => 1.5,
            'suspended_from' => now(), 'suspended_until' => now()->addDays(60)]);
        $this->as($this->admin)->patchJson("/api/admin/users/{$teacher->id}/status", ['status' => 'active'])->assertOk();
        $this->assertNotNull(TeacherSuspension::first()->lifted_at);
        $this->assertSame('active', $teacher->fresh()->status);
    }

    public function test_monitoring_endpoints(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t, 6);
        $this->enrollActive($this->makeStudent(), $course);
        $this->registerAs($this->makeStudent(), $course);   // còn 1 đơn chờ xác nhận

        foreach (range(0, 3) as $i) {
            $this->travelTo($course->sessions[$i]->scheduled_at->copy()->addHours(4));
            $this->artisan('schedule:detect-missed-sessions');
        }

        $sum = $this->as($this->admin)->getJson('/api/admin/monitor/summary')->assertOk();
        $this->assertSame(1, $sum->json('abandoned_courses'));
        $this->assertArrayHasKey('pending_teachers', $sum->json());
        $this->assertNull($sum->json('admin_wallet'));
        $this->assertCount(8, $sum->json('missed_sessions_by_week'));
        $this->assertSame(4, collect($sum->json('missed_sessions_by_week'))->sum('count'));
        $this->assertSame(0, $sum->json('open_courses'));
        $this->assertSame(0, $sum->json('draft_courses'));
        $this->assertSame(0, $sum->json('rejected_courses'));
        $this->assertSame(1, $sum->json('closed_courses'));

        $courses = $this->as($this->admin)->getJson('/api/admin/monitor/abandoned-courses')->assertOk();
        $this->assertSame('abandoned', $courses->json('0.monitor_status'));
        $this->assertSame(4, $courses->json('0.missed_sessions'));
        $this->assertSame(6, $courses->json('0.total_sessions'));

        $this->as($this->admin)->getJson('/api/admin/monitor/transactions')->assertNotFound();
        $this->as($this->admin)->getJson('/api/admin/monitor/abandoned-enrollments')->assertOk()->assertJsonPath('total', 1);
        $this->as($t)->getJson('/api/admin/monitor/summary')->assertStatus(403);
    }

    public function test_admin_dashboard_summary_contains_live_chart_and_overview_data(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(10));
        $teacher = $this->makeTeacher(['subjects' => 'Toán, Vật lý']);
        $this->makeCourse($teacher, 1, ['subject' => 'Toán'], 0);

        $summary = $this->as($this->admin)->getJson('/api/admin/monitor/summary')->assertOk()
            ->assertJsonPath('users_total', 2)
            ->assertJsonPath('teachers_total', 1)
            ->assertJsonPath('teachers_approved', 1)
            ->assertJsonPath('open_courses', 1)
            ->assertJsonPath('sessions_today', 1)
            ->assertJsonPath('open_courses_by_subject.0.subject', 'Toán')
            ->assertJsonPath('open_courses_by_subject.0.count', 1)
            ->assertJsonPath('featured_teachers.0.name', $teacher->full_name)
            ->assertJsonPath('featured_teachers.0.courses', 1);

        $this->assertCount(14, $summary->json('registrations_by_day'));
        $this->assertSame(now()->dayOfWeek, $summary->json('registrations_by_day.13.day'));
        $this->assertSame(1, $summary->json('registrations_by_day.13.count'));
    }

    public function test_admin_monitor_page_renders_every_monitoring_panel_and_keeps_course_actions(): void
    {
        $html = $this->actingAs($this->admin)->get('/admin/monitor')->assertOk()->getContent();

        $this->assertStringContainsString('css/admin-monitor.css', $html);
        $this->assertStringContainsString('js/admin-monitor.js', $html);
        $this->assertStringContainsString('js/admin-courses.js', $html);
        foreach (['monitor-summary-grid', 'barChart', 'donut', 'donutLegend', 'abandoned-tbody', 'courses-tbody', 'c-q', 'c-status', 'c-prev', 'c-next', 'course-detail-modal'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
    }

    public function test_create_admin_command(): void
    {
        $this->artisan('admin:create', ['email' => 'Boss@Example.com', '--password' => 'StrongPass1', '--name' => 'Boss'])->assertSuccessful();
        $user = User::where('email', 'boss@example.com')->first();
        $this->assertSame('admin', $user->role);
        $this->assertTrue(Hash::check('StrongPass1', $user->password_hash));

        $this->artisan('admin:create', ['email' => 'x@example.com', '--password' => 'short'])->assertFailed();
    }

    public function test_seeders_are_idempotent(): void
    {
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\SystemConfigSeeder'])->assertSuccessful();
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\AdminSeeder'])->assertSuccessful();
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\AdminSeeder'])->assertSuccessful();
        $this->assertSame(1, User::where('email', 'admin@giasu.local')->count());
        $this->assertSame(count(config('giasu.defaults')), SystemConfig::count());

        $this->setConfig('abandon_threshold', 9);
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\SystemConfigSeeder']);
        $this->assertSame('9', SystemConfig::getValue('abandon_threshold'), 'Seeder không được ghi đè giá trị admin đã chỉnh');

        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\DemoSeeder'])->assertSuccessful();
        $this->assertNotNull(User::where('email', 'teacher@giasu.local')->first());
    }
}
