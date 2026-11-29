<?php

namespace Tests\Feature;

use App\Models\TeacherProfile;
use App\Models\User;
use Tests\TestCase;

/** Admin: quản lý người dùng và quản lý gia sư (thêm / sửa / xóa). */
class AdminManagementTest extends TestCase
{
    public function test_admin_creates_edits_and_deletes_a_student(): void
    {
        $res = $this->as($this->admin)->postJson('/api/admin/users', [
            'full_name' => 'Học Sinh Mới', 'email' => 'New.Student@Example.com', 'password' => 'Secret123', 'role' => 'student',
        ])->assertCreated();
        $id = $res->json('id');
        $this->assertSame('new.student@example.com', $res->json('email'));

        $this->as($this->admin)->putJson("/api/admin/users/{$id}", ['full_name' => 'Đã Đổi Tên', 'phone' => '0911111111'])
            ->assertOk()->assertJsonPath('full_name', 'Đã Đổi Tên');

        $this->as($this->admin)->putJson("/api/admin/users/{$id}", ['password' => 'NewSecret456'])->assertOk();
        $this->postJson('/api/auth/login', ['email' => 'new.student@example.com', 'password' => 'NewSecret456'])->assertOk();

        $this->as($this->admin)->deleteJson("/api/admin/users/{$id}")->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $id]);
    }

    public function test_user_validation_and_permissions(): void
    {
        $existing = $this->makeStudent(['email' => 'dup@example.com']);

        $this->as($this->admin)->postJson('/api/admin/users', ['full_name' => 'A', 'email' => 'dup@example.com', 'password' => 'Secret123', 'role' => 'student'])->assertStatus(422);
        $this->as($this->admin)->postJson('/api/admin/users', ['full_name' => 'A', 'email' => 'a@example.com', 'password' => 'short', 'role' => 'student'])->assertStatus(422);
        $this->as($this->admin)->postJson('/api/admin/users', ['full_name' => 'A', 'email' => 'a@example.com', 'password' => 'Secret123', 'role' => 'superadmin'])->assertStatus(422);
        $this->as($this->admin)->postJson('/api/admin/users', ['full_name' => 'Admin Mới', 'email' => 'newadmin@example.com', 'password' => 'Secret123', 'role' => 'admin'])
            ->assertCreated()->assertJsonPath('role', 'admin');

        $this->as($this->makeStudent())->postJson('/api/admin/users', [])->assertStatus(403);
        $this->as($this->makeTeacher())->deleteJson("/api/admin/users/{$existing->id}")->assertStatus(403);

        // Không sửa / xóa admin, không tự xóa mình
        $other = User::factory()->admin()->create();
        $this->as($this->admin)->putJson("/api/admin/users/{$other->id}", ['full_name' => 'X'])->assertStatus(403);
        $this->as($this->admin)->deleteJson("/api/admin/users/{$other->id}")->assertStatus(403);
        $this->as($this->admin)->deleteJson("/api/admin/users/{$this->admin->id}")->assertStatus(422);
    }

    public function test_cannot_delete_user_with_open_enrollments(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $student = $this->makeStudent();
        $this->registerAs($student, $course);

        $this->as($this->admin)->deleteJson("/api/admin/users/{$student->id}")->assertStatus(409);
        $this->as($this->admin)->deleteJson("/api/admin/teachers/{$t->teacherProfile->id}")->assertStatus(409);

        // Sau khi gia sư từ chối thì xóa được
        $this->as($t)->postJson('/api/enrollments/'.$student->enrollments()->first()->id.'/reject')->assertOk();
        $this->as($this->admin)->deleteJson("/api/admin/users/{$student->id}")->assertOk();
    }

    public function test_admin_manages_teachers(): void
    {
        $res = $this->as($this->admin)->postJson('/api/admin/teachers', [
            'full_name' => 'Cô Hoa', 'email' => 'hoa@example.com', 'password' => 'Secret123',
            'subjects' => 'Toán, Lý', 'experience_years' => 5, 'bio' => 'GV giỏi',
        ])->assertCreated()->assertJsonPath('review_status', 'approved');
        $pid = $res->json('id');
        $uid = $res->json('user_id');
        $this->assertSame('teacher', User::find($uid)->role);

        $this->as($this->admin)->getJson('/api/admin/teachers?q=Hoa')->assertOk()->assertJsonPath('total', 1);
        $this->as($this->admin)->getJson('/api/admin/teachers?status=pending')->assertOk()->assertJsonPath('total', 0);
        $this->as($this->admin)->getJson('/api/admin/teachers?status=bogus')->assertStatus(422);

        $this->as($this->admin)->putJson("/api/admin/teachers/{$pid}", ['subjects' => 'Hóa', 'review_status' => 'rejected', 'review_note' => 'Thiếu bằng'])
            ->assertOk()->assertJsonPath('subjects', 'Hóa')->assertJsonPath('review_status', 'rejected');
        $this->assertDatabaseHas('notifications', ['user_id' => $uid, 'type' => 'teacher.profile_rejected']);

        $this->as($this->makeStudent())->getJson('/api/admin/teachers')->assertStatus(403);

        $this->as($this->admin)->deleteJson("/api/admin/teachers/{$pid}")->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $uid]);
        $this->assertSame(0, TeacherProfile::where('id', $pid)->count());
    }
}
