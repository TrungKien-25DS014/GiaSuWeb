<?php

namespace Tests\Feature;

use App\Mail\ResetPasswordMail;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/** R1: quên / đặt lại mật khẩu (web) + email tiếng Việt. */
class PasswordResetFlowTest extends TestCase
{
    public function test_forgot_page_shows_three_step_guide_and_expiry_from_config(): void
    {
        config(['auth.passwords.users.expire' => 45]);

        $this->get('/forgot-password')->assertOk()
            ->assertSee('Nhập email bạn đã dùng để đăng ký')
            ->assertSee('Mở thư chúng tôi gửi')
            ->assertSee('Nhập mật khẩu mới rồi đăng nhập lại')
            ->assertSee('Spam')
            ->assertSee('45 phút');
    }

    public function test_known_and_unknown_email_get_identical_response(): void
    {
        Notification::fake();
        $this->makeStudent(['email' => 'known@example.com']);

        $a = $this->from('/forgot-password')->post('/forgot-password', ['email' => 'known@example.com']);
        $b = $this->from('/forgot-password')->post('/forgot-password', ['email' => 'ghost@example.com']);

        $a->assertRedirect('/forgot-password')->assertSessionHas('reset_sent', 'known@example.com');
        $b->assertRedirect('/forgot-password')->assertSessionHas('reset_sent', 'ghost@example.com');
        $this->assertSame($a->getStatusCode(), $b->getStatusCode());

        Notification::assertSentToTimes(User::where('email', 'known@example.com')->first(), ResetPassword::class, 1);
        Notification::assertCount(1);
    }

    public function test_sent_page_has_resend_and_back_to_login(): void
    {
        $this->withSession(['reset_sent' => 'known@example.com'])->get('/forgot-password')->assertOk()
            ->assertSee('Gửi lại')
            ->assertSee('Quay lại đăng nhập')
            ->assertSee('đã đăng ký tài khoản');
    }

    public function test_mail_failure_does_not_leak_existence(): void
    {
        Password::shouldReceive('sendResetLink')->andThrow(new \RuntimeException('SMTP down'));

        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'known@example.com'])
            ->assertRedirect('/forgot-password')
            ->assertSessionHas('reset_sent', 'known@example.com');
    }

    public function test_invalid_email_format_gets_vietnamese_error(): void
    {
        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'khong-hop-le'])
            ->assertSessionHasErrors(['email' => 'Email chưa đúng định dạng, ví dụ: ban@email.com.']);
    }

    public function test_reset_mail_is_vietnamese_with_button_fallback_link_and_config_expiry(): void
    {
        config(['auth.passwords.users.expire' => 45]);
        Notification::fake();
        $user = $this->makeStudent(['email' => 'mailme@example.com', 'full_name' => 'Nguyễn An']);

        Password::sendResetLink(['email' => 'mailme@example.com']);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use ($user) {
            $mail = $n->toMail($user);
            $this->assertInstanceOf(ResetPasswordMail::class, $mail);
            $this->assertTrue($mail->hasTo('mailme@example.com'));
            $this->assertStringContainsString('Đặt lại mật khẩu', $mail->envelope()->subject);

            $html = $mail->render();
            $this->assertStringContainsString('Xin chào Nguyễn An', $html);
            $this->assertStringContainsString('45 phút', $html);
            $this->assertStringContainsString('sao chép đường dẫn', $html);
            $this->assertStringContainsString('hãy bỏ qua thư này', $html);
            $this->assertStringContainsString('/reset-password/'.$n->token, $html);

            return true;
        });
    }

    public function test_reset_with_valid_token_changes_password_and_redirects_to_login(): void
    {
        $user = $this->makeStudent(['email' => 'reset@example.com']);
        $token = Password::createToken($user);

        $this->post('/reset-password', [
            'token' => $token, 'email' => 'reset@example.com',
            'password' => 'Brand@New1', 'password_confirmation' => 'Brand@New1',
        ])->assertRedirect(route('login'))->assertSessionHas('success');

        $this->assertTrue(Hash::check('Brand@New1', $user->fresh()->password_hash));
    }

    public function test_reset_with_bad_token_shows_friendly_error(): void
    {
        $this->makeStudent(['email' => 'reset2@example.com']);

        $this->from('/reset-password/x')->post('/reset-password', [
            'token' => 'sai-token', 'email' => 'reset2@example.com',
            'password' => 'Brand@New1', 'password_confirmation' => 'Brand@New1',
        ])->assertSessionHasErrors(['token' => 'Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn.']);

        $this->get('/reset-password/x?email=reset2@example.com')->assertOk()
            ->assertSee('Tối thiểu 8 ký tự');
    }

    public function test_reset_validates_password_rules_in_vietnamese(): void
    {
        $this->from('/reset-password/x')->post('/reset-password', [
            'token' => 'x', 'email' => 'a@example.com', 'password' => 'ngan', 'password_confirmation' => 'ngan',
        ])->assertSessionHasErrors(['password' => 'Mật khẩu mới phải có ít nhất 8 ký tự.']);

        $this->from('/reset-password/x')->post('/reset-password', [
            'token' => 'x', 'email' => 'a@example.com', 'password' => 'Password@1', 'password_confirmation' => 'khac-nhau',
        ])->assertSessionHasErrors(['password' => 'Mật khẩu nhập lại chưa khớp.']);
    }
}
