<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Quản lý người dùng chung (Admin): tạo 3 vai trò, phân quyền, thống kê thật (online / đang dạy / khóa), bảo vệ tài khoản. */
class AdminUsersAndStatsTest extends TestCase
{
    private function payload(array $over = []): array
    {
        return array_merge(['full_name' => 'Người Mới', 'email' => 'moi@example.com', 'password' => 'Secret123', 'role' => 'student'], $over);
    }

    public function test_admin_creates_student_teacher_and_admin(): void
    {
        $this->as($this->admin)->postJson('/api/admin/users', $this->payload())->assertCreated()->assertJsonPath('role', 'student');

        $t = $this->as($this->admin)->postJson('/api/admin/users', $this->payload([
            'email' => 'gs@example.com', 'role' => 'teacher', 'subjects' => 'Toán, Lý', 'experience_years' => 3,
        ]))->assertCreated()->assertJsonPath('role', 'teacher')->assertJsonPath('teacher_profile.subjects', 'Toán, Lý');
        $this->assertDatabaseHas('teacher_profiles', ['user_id' => $t->json('id'), 'review_status' => 'approved']);

        // Có thể chọn để hồ sơ gia sư đi theo quy trình xác minh (chờ duyệt)
        $p = $this->as($this->admin)->postJson('/api/admin/users', $this->payload(['email' => 'gs2@example.com', 'role' => 'teacher', 'review_status' => 'pending']))->assertCreated();
        $this->assertDatabaseHas('teacher_profiles', ['user_id' => $p->json('id'), 'review_status' => 'pending']);

        $a = $this->as($this->admin)->postJson('/api/admin/users', $this->payload(['email' => 'ad@example.com', 'role' => 'admin']))->assertCreated()->assertJsonPath('role', 'admin');
        $created = User::findOrFail($a->json('id'));
        $this->assertTrue(Hash::check('Secret123', $created->password_hash)); // mật khẩu đã hash
        $this->assertDatabaseMissing('teacher_profiles', ['user_id' => $created->id]);
    }

    public function test_non_admin_cannot_create_admin_or_any_account(): void
    {
        foreach ([$this->makeStudent(), $this->makeTeacher()] as $user) {
            $this->as($user)->postJson('/api/admin/users', $this->payload(['role' => 'admin']))->assertStatus(403);
        }
        $this->assertDatabaseMissing('users', ['email' => 'moi@example.com']);
    }

    public function test_duplicate_email_and_invalid_role_are_rejected(): void
    {
        $this->makeStudent(['email' => 'trung@example.com']);
        $this->as($this->admin)->postJson('/api/admin/users', $this->payload(['email' => 'TRUNG@example.com']))->assertStatus(422);
        $this->as($this->admin)->postJson('/api/admin/users', $this->payload(['role' => 'superadmin']))->assertStatus(422);
    }

    public function test_locked_account_cannot_use_the_api(): void
    {
        $s = $this->makeStudent();
        $this->as($this->admin)->patchJson("/api/admin/users/{$s->id}/status", ['status' => 'suspended', 'duration_days' => 7, 'reason' => 'Vi phạm quy định'])->assertOk();
        $this->as($s->fresh())->getJson('/api/my-courses')->assertStatus(403);
    }

    public function test_admin_cannot_lock_or_delete_self_or_other_admins_and_role_cannot_change(): void
    {
        $other = User::factory()->admin()->create();
        $this->as($this->admin)->patchJson("/api/admin/users/{$this->admin->id}/status", ['status' => 'suspended'])->assertStatus(422);
        $this->as($this->admin)->deleteJson("/api/admin/users/{$this->admin->id}")->assertStatus(422);
        $this->as($this->admin)->patchJson("/api/admin/users/{$other->id}/status", ['status' => 'suspended'])->assertStatus(403);
        $this->as($this->admin)->deleteJson("/api/admin/users/{$other->id}")->assertStatus(403);

        // Tự sửa hồ sơ được, nhưng không đổi được role qua update
        $this->as($this->admin)->putJson("/api/admin/users/{$this->admin->id}", ['full_name' => 'Admin Đổi Tên', 'role' => 'student'])->assertOk();
        $this->assertSame('admin', $this->admin->fresh()->role);
        $this->assertSame('Admin Đổi Tên', $this->admin->fresh()->full_name);
    }

    public function test_cannot_delete_teacher_who_is_live_or_has_open_course(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $this->as($this->admin)->deleteJson("/api/admin/users/{$t->id}")->assertStatus(409); // khóa đang mở

        $course->update(['status' => 'draft']);
        $course->sessions->first()->liveSession()->create(['room_id' => 'r1', 'started_at' => now()]);
        $this->as($this->admin)->deleteJson("/api/admin/users/{$t->id}")->assertStatus(409); // đang live
    }

    public function test_stats_are_computed_from_real_data(): void
    {
        $online = $this->makeStudent(['last_seen_at' => now()->subMinute()]);
        $this->makeStudent(['last_seen_at' => now()->subMinutes(30)]); // quá hạn online
        $this->makeStudent();                                           // chưa từng hoạt động
        $this->makeStudent(['status' => 'suspended']);
        $teaching = $this->makeTeacher();
        $idle = $this->makeTeacher();

        $course = $this->makeCourse($teaching);
        $this->makeCourse($idle);
        $live = $course->sessions->first()->liveSession()->create(['room_id' => 'r1', 'started_at' => now()]);

        $res = $this->as($this->admin)->getJson('/api/admin/users/stats')->assertOk();
        $res->assertJsonPath('total_students', 4)->assertJsonPath('total_teachers', 2)
            ->assertJsonPath('online_students', 1)->assertJsonPath('suspended_accounts', 1)->assertJsonPath('teaching_teachers', 1);

        // Kết thúc buổi live => không còn "đang dạy"
        $live->update(['ended_at' => now()]);
        $this->as($this->admin)->getJson('/api/admin/users/stats')->assertJsonPath('teaching_teachers', 0);

        // Danh sách gắn đúng cờ online / thông tin gia sư
        $list = $this->as($this->admin)->getJson('/api/admin/users?role=student')->assertOk();
        $row = collect($list->json('data'))->firstWhere('id', $online->id);
        $this->assertTrue($row['is_online']);
        $teachRow = collect($this->as($this->admin)->getJson('/api/admin/users?role=teacher')->json('data'))->firstWhere('id', $idle->id);
        $this->assertSame(1, $teachRow['teacher_profile']['courses_count']);
    }

    public function test_heartbeat_marks_user_online_and_only_admin_sees_stats(): void
    {
        $s = $this->makeStudent();
        $this->assertFalse($s->fresh()->isOnline());
        $this->as($s)->getJson('/api/presence/ping')->assertNoContent();
        $this->assertTrue($s->fresh()->isOnline());

        $this->as($s)->getJson('/api/admin/users/stats')->assertStatus(403);
        $this->as($this->makeTeacher())->getJson('/api/admin/users/stats')->assertStatus(403);
    }

    public function test_users_page_renders_for_admin_and_old_teachers_url_redirects(): void
    {
        $this->actingAs($this->admin)->get('/admin/users')->assertOk()
            ->assertSee('Quản lý người dùng')
            ->assertSee('id="user-stats"', false)
            ->assertSee('id="user-form"', false)
            ->assertSee('id="users-tbody"', false)
            ->assertSee('id="lock-modal"', false)
            ->assertSee('id="detail-modal-user"', false)
            ->assertSee('admin-users.css');
        $this->actingAs($this->admin)->get('/admin/teachers')->assertRedirect(route('admin.users', ['role' => 'teacher']));
    }
}
