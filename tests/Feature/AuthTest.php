<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthTest extends TestCase
{
    public function test_student_can_register_and_receives_token_and_contact_fields(): void
    {
        $res = $this->postJson('/api/auth/register', [
            'full_name' => 'Học Sinh A', 'email' => 'A@Example.com', 'password' => 'Password@1',
            'password_confirmation' => 'Password@1', 'role' => 'student', 'birth_year' => 2008, 'phone' => '0912345678',
        ])->assertCreated();

        $res->assertJsonPath('user.email', 'a@example.com')->assertJsonPath('user.role', 'student');
        $this->assertNotEmpty($res->json('token'));
        $this->assertArrayNotHasKey('password_hash', $res->json('user'));
    }

    public function test_teacher_registration_creates_pending_profile(): void
    {
        $this->postJson('/api/auth/register', [
            'full_name' => 'Gia Sư B', 'email' => 'b@example.com', 'password' => 'Password@1',
            'password_confirmation' => 'Password@1', 'role' => 'teacher',
        ])->assertCreated()->assertJsonMissingPath('token');

        $user = User::where('email', 'b@example.com')->first();
        $this->assertSame('pending', $user->teacherProfile->review_status);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_teacher_only_logs_in_on_web_and_api_after_approval(): void
    {
        $teacher = $this->makeTeacher(['review_status' => 'pending']);
        $credentials = ['email' => $teacher->email, 'password' => 'Password@123'];

        foreach (['pending', 'rejected'] as $status) {
            $teacher->teacherProfile->update(['review_status' => $status]);
            $this->postJson('/api/auth/login', $credentials)->assertForbidden();
            $this->post('/login', $credentials)->assertSessionHasErrors('email');
            $this->assertGuest();
        }

        $this->travel(1)->minutes();
        $teacher->teacherProfile->update(['review_status' => 'approved']);
        $this->postJson('/api/auth/login', $credentials)->assertOk()->assertJsonStructure(['token']);
        $this->post('/login', $credentials)->assertRedirect(route('teacher.dashboard'));
        $this->assertAuthenticatedAs($teacher);
    }

    public function test_rejected_teacher_cannot_keep_using_a_previously_issued_session_or_token(): void
    {
        $teacher = $this->makeTeacher();
        $token = $teacher->createToken('old')->plainTextToken;
        $teacher->teacherProfile->update(['review_status' => 'rejected']);

        $this->withToken($token)->getJson('/api/auth/me')->assertForbidden();
        $this->asGuest();
        $this->actingAs($teacher)->get('/teacher')->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_cannot_self_register_as_admin_and_validation_rules(): void
    {
        $base = ['full_name' => 'X', 'email' => 'x@example.com', 'password' => 'Password@1', 'password_confirmation' => 'Password@1'];

        $this->postJson('/api/auth/register', $base + ['role' => 'admin'])->assertStatus(422)->assertJsonValidationErrors('role');
        $this->postJson('/api/auth/register', ['role' => 'student', 'password' => 'short', 'password_confirmation' => 'short'] + $base)
            ->assertStatus(422);
        $this->makeStudent(['email' => 'dup@example.com']);
        $this->postJson('/api/auth/register', ['email' => 'dup@example.com', 'role' => 'student'] + $base)->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_login_success_and_failure(): void
    {
        $user = $this->makeStudent(['email' => 'l@example.com']);

        $this->postJson('/api/auth/login', ['email' => 'l@example.com', 'password' => 'Password@123'])
            ->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'email']]);
        $this->postJson('/api/auth/login', ['email' => 'l@example.com', 'password' => 'wrong'])->assertStatus(401);
        $this->postJson('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'x'])->assertStatus(401);
    }

    public function test_suspended_and_banned_cannot_login_nor_use_existing_token(): void
    {
        $suspended = $this->makeStudent(['email' => 's@example.com', 'status' => 'suspended']);
        $banned = $this->makeStudent(['email' => 'b2@example.com', 'status' => 'banned']);

        $this->postJson('/api/auth/login', ['email' => 's@example.com', 'password' => 'Password@123'])->assertStatus(403);
        $this->postJson('/api/auth/login', ['email' => 'b2@example.com', 'password' => 'Password@123'])->assertStatus(403);

        // token còn hạn nhưng tài khoản bị khóa giữa chừng => bị chặn ở middleware "active"
        $this->as($suspended)->getJson('/api/auth/me')->assertStatus(403);
        $this->as($banned)->getJson('/api/auth/me')->assertStatus(403);
    }

    public function test_me_requires_auth_and_logout_revokes_token(): void
    {
        $this->getJson('/api/auth/me')->assertStatus(401)->assertJson(['message' => 'Chưa đăng nhập hoặc token đã hết hạn']);

        $user = $this->makeStudent(['email' => 'm@example.com']);
        $token = $this->postJson('/api/auth/login', ['email' => 'm@example.com', 'password' => 'Password@123'])->json('token');

        $this->withHeader('Authorization', "Bearer $token")->getJson('/api/auth/me')->assertOk()->assertJsonPath('email', 'm@example.com');
        $this->withHeader('Authorization', "Bearer $token")->postJson('/api/auth/logout')->assertOk();
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_update_profile_and_change_password(): void
    {
        $user = $this->makeStudent(['email' => 'p@example.com']);

        $this->as($user)->patchJson('/api/auth/me', ['full_name' => 'Tên Mới', 'phone' => '0900000009'])
            ->assertOk()->assertJsonPath('full_name', 'Tên Mới');

        $this->as($user)->postJson('/api/auth/change-password', [
            'current_password' => 'sai', 'password' => 'NewPassword@1', 'password_confirmation' => 'NewPassword@1',
        ])->assertStatus(422);

        $token = $user->createToken('x')->plainTextToken;
        $this->withHeader('Authorization', "Bearer $token")->postJson('/api/auth/change-password', [
            'current_password' => 'Password@123', 'password' => 'NewPassword@1', 'password_confirmation' => 'NewPassword@1',
        ])->assertOk();

        $this->postJson('/api/auth/login', ['email' => 'p@example.com', 'password' => 'NewPassword@1'])->assertOk();
    }

    public function test_forgot_and_reset_password_flow(): void
    {
        Notification::fake();
        $user = $this->makeStudent(['email' => 'f@example.com']);

        // Email không tồn tại vẫn trả cùng thông điệp (không lộ user)
        $this->postJson('/api/auth/forgot-password', ['email' => 'ghost@example.com'])->assertOk();
        Notification::assertNothingSent();

        $this->postJson('/api/auth/forgot-password', ['email' => 'f@example.com'])->assertOk();

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($n) use (&$token, $user) {
            $token = $n->token;
            $url = ResetPassword::$createUrlCallback ? call_user_func(ResetPassword::$createUrlCallback, $user, $n->token) : '';
            $this->assertStringStartsWith(url('/reset-password/'), $url);

            return true;
        });

        $this->postJson('/api/auth/reset-password', [
            'token' => 'sai', 'email' => 'f@example.com', 'password' => 'Brand@New1', 'password_confirmation' => 'Brand@New1',
        ])->assertStatus(422);

        $this->postJson('/api/auth/reset-password', [
            'token' => $token, 'email' => 'f@example.com', 'password' => 'Brand@New1', 'password_confirmation' => 'Brand@New1',
        ])->assertOk();

        $this->postJson('/api/auth/login', ['email' => 'f@example.com', 'password' => 'Brand@New1'])->assertOk();
    }

    public function test_role_middleware_blocks_wrong_roles(): void
    {
        $student = $this->makeStudent();
        $teacher = $this->makeTeacher();

        $this->as($student)->getJson('/api/admin/users')->assertStatus(403);
        $this->as($teacher)->getJson('/api/admin/users')->assertStatus(403);
        $this->as($teacher)->getJson('/api/my-courses')->assertStatus(403);
        $this->as($student)->postJson('/api/courses', [])->assertStatus(403);
        $this->as($student)->getJson('/api/teacher/profile')->assertStatus(403);
        $this->as($this->admin)->getJson('/api/admin/users')->assertOk();
    }

    public function test_invalid_uuid_and_unknown_ids_return_json_404(): void
    {
        $this->getJson('/api/courses/not-a-uuid')->assertStatus(404)->assertJson(['message' => 'Không tìm thấy dữ liệu yêu cầu']);
        $this->getJson('/api/courses/'.Str::uuid())->assertStatus(404);
        $this->getJson('/api/does-not-exist')->assertStatus(404);
    }
}
