<?php

namespace Tests\Feature;

use App\Mail\UserSuspendedMail;
use App\Mail\UserUnsuspendedMail;
use App\Models\Notification;
use App\Models\TeacherSuspension;
use App\Models\User;
use App\Models\UserSuspension;
use App\Services\RatingService;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Phần 4 / R3: khóa tài khoản có thời hạn / vĩnh viễn, thông báo, thông điệp đăng nhập, tự mở khóa, phối hợp với khóa rating. */
class Phase4SuspensionTest extends TestCase
{
    private function lock(User $user, array $body)
    {
        return $this->as($this->admin)->patchJson("/api/admin/users/{$user->id}/status", $body);
    }

    public function test_timed_lock_stores_details_notifies_and_sends_one_mail(): void
    {
        Mail::fake();
        $s = $this->makeStudent(['email' => 'hs@example.com']);
        $s->createToken('x');

        $this->lock($s, ['status' => 'suspended', 'duration_days' => 7, 'reason' => 'Spam nội dung quảng cáo'])
            ->assertOk()->assertJsonPath('status', 'suspended')->assertJsonPath('suspension.permanent', false);

        $row = UserSuspension::where('user_id', $s->id)->firstOrFail();
        $this->assertSame('Spam nội dung quảng cáo', $row->reason);
        $this->assertSame($this->admin->id, $row->suspended_by);
        $this->assertNull($row->lifted_at);
        $this->assertEqualsWithDelta(7 * 86400, $row->suspended_until->diffInSeconds($row->suspended_from), 5);
        $this->assertSame(0, $s->tokens()->count(), 'Khóa phải thu hồi token ngay');
        $this->assertTrue(Notification::where('user_id', $s->id)->where('type', 'account.suspended')->exists());
        Mail::assertSent(UserSuspendedMail::class, 1);
        Mail::assertSent(UserSuspendedMail::class, fn ($m) => $m->hasTo('hs@example.com'));
    }

    public function test_permanent_lock_uses_banned_without_expiry(): void
    {
        Mail::fake();
        $s = $this->makeStudent();

        $this->lock($s, ['status' => 'banned', 'reason' => 'Vi phạm nghiêm trọng quy định'])->assertOk()->assertJsonPath('suspension.permanent', true);

        $this->assertSame('banned', $s->fresh()->status);
        $this->assertNull(UserSuspension::where('user_id', $s->id)->first()->suspended_until);
        Mail::assertSent(UserSuspendedMail::class, fn ($m) => $m->suspension->isPermanent());
    }

    public function test_lock_validation_rules(): void
    {
        Mail::fake();
        $s = $this->makeStudent();

        $this->lock($s, ['status' => 'suspended', 'duration_days' => 7])->assertStatus(422)->assertJsonValidationErrors('reason');            // thiếu lý do
        $this->lock($s, ['status' => 'suspended', 'duration_days' => 7, 'reason' => 'abc'])->assertStatus(422);                                // quá ngắn
        $this->lock($s, ['status' => 'banned'])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->lock($s, ['status' => 'suspended', 'reason' => 'Có lý do nhưng thiếu thời gian'])->assertStatus(422);                           // phải chọn thời gian hoặc vĩnh viễn
        $this->lock($s, ['status' => 'suspended', 'duration_days' => 366, 'reason' => 'Quá giới hạn thời gian'])->assertStatus(422);
        $this->lock($s, ['status' => 'suspended', 'duration_days' => 0, 'reason' => 'Số ngày không hợp lệ'])->assertStatus(422);
        $this->lock($s, ['status' => 'suspended', 'until' => now()->subDay()->toIso8601String(), 'reason' => 'Thời điểm đã qua'])->assertStatus(422)->assertJsonValidationErrors('until');
        $this->lock($s, ['status' => 'suspended', 'until' => now()->addDays(400)->toIso8601String(), 'reason' => 'Vượt quá 365 ngày'])->assertStatus(422)->assertJsonValidationErrors('until');

        $this->assertSame('active', $s->fresh()->status);
        $this->assertSame(0, UserSuspension::count());
        Mail::assertNothingSent();

        // Ngày giờ tự chọn hợp lệ
        $until = now()->addDays(10)->setSecond(0);
        $this->lock($s, ['status' => 'suspended', 'until' => $until->toIso8601String(), 'reason' => 'Khóa theo ngày tự chọn'])->assertOk();
        $this->assertEqualsWithDelta($until->timestamp, UserSuspension::first()->suspended_until->timestamp, 2);
    }

    public function test_cannot_lock_self_or_other_admins(): void
    {
        Mail::fake();
        $other = User::factory()->admin()->create();
        $body = ['status' => 'suspended', 'duration_days' => 3, 'reason' => 'Thử khóa admin'];

        $this->lock($this->admin, $body)->assertStatus(422);
        $this->lock($other, $body)->assertStatus(403);
        $this->assertSame(0, UserSuspension::count());
        Mail::assertNothingSent();
    }

    public function test_mail_failure_does_not_undo_the_lock(): void
    {
        $s = $this->makeStudent();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));

        $this->lock($s, ['status' => 'suspended', 'duration_days' => 3, 'reason' => 'Thử lỗi gửi thư'])->assertOk();

        $this->assertSame('suspended', $s->fresh()->status);
        $this->assertSame(1, UserSuspension::count());
        $this->assertTrue(Notification::where('user_id', $s->id)->where('type', 'account.suspended')->exists());
    }

    public function test_login_message_matches_the_kind_of_lock_web_and_api(): void
    {
        Mail::fake();
        $timed = $this->makeStudent(['email' => 'timed@example.com']);
        $perm = $this->makeStudent(['email' => 'perm@example.com']);
        $this->lock($timed, ['status' => 'suspended', 'duration_days' => 14, 'reason' => 'Bình luận xúc phạm'])->assertOk();
        $this->lock($perm, ['status' => 'banned', 'reason' => 'Giả mạo thông tin'])->assertOk();

        $until = UserSuspension::where('user_id', $timed->id)->first()->suspended_until;
        $expectedTimed = 'Tài khoản của bạn bị tạm khóa đến '.$until->format('H:i').' ngày '.$until->format('d/m/Y').'. Lý do: Bình luận xúc phạm';

        $api = $this->postJson('/api/auth/login', ['email' => 'timed@example.com', 'password' => 'Password@123'])->assertStatus(403);
        $this->assertSame($expectedTimed, $api->json('message'));
        $this->assertStringNotContainsString('đánh giá thấp', $api->json('message'));

        $apiPerm = $this->postJson('/api/auth/login', ['email' => 'perm@example.com', 'password' => 'Password@123'])->assertStatus(403);
        $this->assertSame('Tài khoản của bạn đã bị khóa vĩnh viễn. Lý do: Giả mạo thông tin', $apiPerm->json('message'));

        $this->post('/login', ['email' => 'timed@example.com', 'password' => 'Password@123'])->assertSessionHasErrors(['email' => $expectedTimed]);
        $this->post('/login', ['email' => 'perm@example.com', 'password' => 'Password@123'])
            ->assertSessionHasErrors(['email' => 'Tài khoản của bạn đã bị khóa vĩnh viễn. Lý do: Giả mạo thông tin']);

        // Phiên / token cũ cũng nhận đúng thông điệp
        $this->as($timed->fresh())->getJson('/api/my-courses')->assertStatus(403)->assertJsonPath('message', $expectedTimed);
    }

    public function test_rating_lock_keeps_its_own_message(): void
    {
        $t = $this->makeTeacher();
        $t->update(['status' => 'suspended']);
        TeacherSuspension::create(['teacher_id' => $t->teacherProfile->id, 'month_key' => '2026-01', 'avg_rating' => 1.5, 'suspended_from' => now(), 'suspended_until' => now()->addDays(30)]);

        $r = $this->postJson('/api/auth/login', ['email' => $t->email, 'password' => 'Password@123'])->assertStatus(403);
        $this->assertStringContainsString('đánh giá thấp/nghỉ ngang', $r->json('message'));
    }

    public function test_manual_unlock_clears_lock_and_notifies(): void
    {
        Mail::fake();
        $s = $this->makeStudent();
        $this->lock($s, ['status' => 'suspended', 'duration_days' => 30, 'reason' => 'Khóa thử nghiệm'])->assertOk();

        $this->lock($s, ['status' => 'active'])->assertOk()->assertJsonPath('status', 'active')->assertJsonPath('suspension', null);

        $this->assertSame('active', $s->fresh()->status);
        $this->assertNotNull(UserSuspension::first()->lifted_at);
        $this->assertTrue(Notification::where('user_id', $s->id)->where('type', 'account.unsuspended')->exists());
        Mail::assertSent(UserUnsuspendedMail::class, 1);

        // Mở khóa tài khoản vốn đang active: không gửi thêm gì
        $this->lock($s, ['status' => 'active'])->assertOk();
        Mail::assertSent(UserUnsuspendedMail::class, 1);
    }

    public function test_user_list_and_detail_expose_lock_info_to_admin(): void
    {
        Mail::fake();
        $s = $this->makeStudent(['full_name' => 'Bị Khóa Thử']);
        $this->lock($s, ['status' => 'suspended', 'duration_days' => 5, 'reason' => 'Lý do hiển thị cho admin'])->assertOk();

        $row = collect($this->as($this->admin)->getJson('/api/admin/users?q=Bị Khóa Thử')->assertOk()->json('data'))->first();
        $this->assertSame('Lý do hiển thị cho admin', $row['suspension']['reason']);
        $this->assertSame($this->admin->full_name, $row['suspension']['suspended_by_name']);
        $this->assertNotEmpty($row['suspension']['suspended_until']);

        $this->as($this->admin)->getJson("/api/admin/users/{$s->id}")->assertOk()->assertJsonPath('suspension.reason', 'Lý do hiển thị cho admin');
    }

    public function test_job_lifts_only_expired_timed_locks_and_never_permanent(): void
    {
        Mail::fake();
        $timed = $this->makeStudent();
        $perm = $this->makeStudent();
        $later = $this->makeStudent();
        $this->lock($timed, ['status' => 'suspended', 'duration_days' => 1, 'reason' => 'Khóa một ngày'])->assertOk();
        $this->lock($perm, ['status' => 'banned', 'reason' => 'Khóa vĩnh viễn thử'])->assertOk();
        $this->lock($later, ['status' => 'suspended', 'duration_days' => 30, 'reason' => 'Khóa ba mươi ngày'])->assertOk();

        $this->artisan('schedule:lift-suspensions')->assertSuccessful();
        $this->assertSame('suspended', $timed->fresh()->status, 'Chưa hết hạn thì chưa mở');

        $this->travelTo(now()->addDays(2));
        $this->artisan('schedule:lift-suspensions')->assertSuccessful();

        $this->assertSame('active', $timed->fresh()->status);
        $this->assertSame('banned', $perm->fresh()->status, 'Khóa vĩnh viễn không bao giờ tự mở');
        $this->assertSame('suspended', $later->fresh()->status);
        $this->assertNotNull(UserSuspension::where('user_id', $timed->id)->first()->lifted_at);
        $this->assertNull(UserSuspension::where('user_id', $perm->id)->first()->lifted_at);
        $this->assertTrue(Notification::where('user_id', $timed->id)->where('type', 'account.unsuspended')->exists());
        Mail::assertSent(UserUnsuspendedMail::class, 1);
        Mail::assertSent(UserUnsuspendedMail::class, fn ($m) => $m->automatic && $m->hasTo($timed->email));

        // Chạy lại: không gửi lặp
        $this->artisan('schedule:lift-suspensions')->assertSuccessful();
        Mail::assertSent(UserUnsuspendedMail::class, 1);
    }

    public function test_rating_job_does_not_open_an_account_still_locked_by_admin(): void
    {
        Mail::fake();
        $t = $this->makeTeacher();
        // Đợt khóa rating đã hết hạn nhưng admin vừa khóa thêm 30 ngày
        TeacherSuspension::create(['teacher_id' => $t->teacherProfile->id, 'month_key' => '2026-01', 'avg_rating' => 1.2, 'suspended_from' => now()->subDays(40), 'suspended_until' => now()->subDay()]);
        $t->update(['status' => 'suspended']);
        $this->lock($t, ['status' => 'suspended', 'duration_days' => 30, 'reason' => 'Khóa thủ công kèm rating'])->assertOk();

        app(RatingService::class)->liftExpiredSuspensions();

        $this->assertSame('suspended', $t->fresh()->status, 'Khóa admin còn hiệu lực => job rating không được mở');
        $this->assertNotNull(TeacherSuspension::first()->lifted_at, 'Đợt rating hết hạn vẫn được đóng');
        $this->assertNull(UserSuspension::first()->lifted_at);
    }

    public function test_rating_job_does_not_open_a_permanently_banned_account(): void
    {
        Mail::fake();
        $t = $this->makeTeacher();
        TeacherSuspension::create(['teacher_id' => $t->teacherProfile->id, 'month_key' => '2026-01', 'avg_rating' => 1.2, 'suspended_from' => now()->subDays(40), 'suspended_until' => now()->subDay()]);
        $this->lock($t, ['status' => 'banned', 'reason' => 'Khóa vĩnh viễn gia sư'])->assertOk();

        app(RatingService::class)->liftExpiredSuspensions();
        $this->artisan('schedule:lift-suspensions')->assertSuccessful();

        $this->assertSame('banned', $t->fresh()->status);
    }

    public function test_admin_job_does_not_close_an_account_with_a_still_active_rating_lock(): void
    {
        Mail::fake();
        $t = $this->makeTeacher();
        $this->lock($t, ['status' => 'suspended', 'duration_days' => 1, 'reason' => 'Khóa ngắn hạn thử'])->assertOk();
        // Sau đó gia sư bị khóa thêm theo rating 60 ngày
        TeacherSuspension::create(['teacher_id' => $t->teacherProfile->id, 'month_key' => '2026-01', 'avg_rating' => 1.2, 'suspended_from' => now(), 'suspended_until' => now()->addDays(60)]);

        $this->travelTo(now()->addDays(2)); // khóa admin hết hạn, khóa rating còn
        $this->artisan('schedule:lift-suspensions')->assertSuccessful();

        $this->assertSame('suspended', $t->fresh()->status, 'Còn khóa rating hiệu lực => giữ nguyên');
        $this->assertNotNull(UserSuspension::first()->lifted_at);
        Mail::assertNotSent(UserUnsuspendedMail::class);

        // Khi khóa rating cũng hết hạn thì mở
        $this->travelTo(now()->addDays(61));
        $this->artisan('schedule:lift-suspensions')->assertSuccessful();
        $this->assertSame('active', $t->fresh()->status);
    }

    public function test_relocking_closes_the_previous_lock_and_keeps_history(): void
    {
        Mail::fake();
        $s = $this->makeStudent();
        $this->lock($s, ['status' => 'suspended', 'duration_days' => 3, 'reason' => 'Đợt khóa đầu tiên'])->assertOk();
        $this->lock($s, ['status' => 'banned', 'reason' => 'Nâng lên khóa vĩnh viễn'])->assertOk();

        $this->assertSame(2, UserSuspension::where('user_id', $s->id)->count());
        $this->assertSame(1, UserSuspension::where('user_id', $s->id)->whereNull('lifted_at')->count());
        $this->assertSame('banned', $s->fresh()->status);
    }

    public function test_users_page_ships_the_lock_dialog(): void
    {
        $html = $this->actingAs($this->admin)->get('/admin/users')->assertOk()->getContent();
        $this->assertStringContainsString('id="lock-modal"', $html);
        $this->assertStringContainsString('value="forever"', $html);
        $this->assertStringContainsString('id="lock-reason"', $html);
    }
}
