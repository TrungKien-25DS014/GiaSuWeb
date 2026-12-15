<?php

namespace Tests\Feature;

use App\Mail\TeacherApprovedMail;
use App\Models\Notification;
use App\Models\TeacherDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** R3: đăng ký gia sư mở rộng (web) + email duyệt ở cả hai đường duyệt. */
class TeacherRegistrationTest extends TestCase
{
    private function base(array $over = []): array
    {
        return array_merge([
            'full_name' => 'Gia Sư Mới', 'email' => 'gs.moi@example.com', 'password' => 'Password@123',
            'password_confirmation' => 'Password@123', 'role' => 'teacher', 'terms' => '1',
        ], $over);
    }

    private function register(array $over = [], bool $withFields = true)
    {
        $payload = $this->base($over) + ($withFields ? $this->teacherRegistrationFields() : []);

        return $this->from('/register')->post('/register', $payload);
    }

    // ------------------------------------------------------------------ Đăng ký

    public function test_teacher_registers_with_profile_cv_and_credentials_on_private_disk(): void
    {
        Storage::fake('local');

        $this->register([
            'subjects' => 'Toán, Lý',
            'credentials' => [$this->tinyPng('bang1.png'), $this->tinyPng('bang2.png')],
        ])->assertRedirect(route('login'))->assertSessionHas('success');

        $user = User::where('email', 'gs.moi@example.com')->firstOrFail();
        $profile = $user->teacherProfile;
        $this->assertSame('pending', $profile->review_status);
        $this->assertStringContainsString('gia sư tận tâm', $profile->bio);
        $this->assertSame('Hai năm dạy kèm Toán cấp 3 tại trung tâm.', $profile->experience);
        $this->assertSame('Toán, Lý', $profile->subjects);

        $docs = TeacherDocument::where('teacher_id', $profile->id)->get();
        $this->assertCount(1, $docs->where('type', 'cv'));
        $this->assertCount(2, $docs->where('type', 'certificate'));
        foreach ($docs as $d) {
            Storage::disk('local')->assertExists($d->path); // disk private
            $this->assertFalse($d->is_public);
            $this->assertSame('image/png', $d->mime_type);
        }

        $this->assertTrue(Notification::where('user_id', $this->admin->id)->where('type', 'admin.teacher_pending')->exists());
        $this->assertTrue(Notification::where('user_id', $user->id)->where('type', 'teacher.profile_submitted')->exists());
        $this->assertGuest();
    }

    public function test_credentials_are_optional(): void
    {
        Storage::fake('local');
        $this->register()->assertRedirect(route('login'));
        $this->assertSame(1, TeacherDocument::count());
    }

    public function test_teacher_registration_modal_preserves_the_guest_confirmation(): void
    {
        Storage::fake('local');

        $this->withHeader('Accept', 'application/json')
            ->register()->assertCreated()->assertJsonPath('redirect', route('login'))->assertSessionHas('success');
        $this->assertGuest();
        $this->get(route('login'), ['Accept' => 'text/html'])->assertSee('Hồ sơ của bạn đang chờ admin xem xét.');
    }

    public function test_student_registration_is_unchanged_and_ignores_teacher_fields(): void
    {
        Storage::fake('local');
        $this->register(['role' => 'student', 'email' => 'hs@example.com'], false)->assertRedirect(route('student.dashboard'));
        auth()->logout(); // route /register chỉ dành cho khách

        $this->register(['role' => 'student', 'email' => 'hs2@example.com', 'bio' => 'x']) // trường gia sư gửi thừa bị bỏ qua
            ->assertRedirect(route('student.dashboard'));

        $this->assertNull(User::where('email', 'hs2@example.com')->first()->teacherProfile);
        $this->assertSame(0, TeacherDocument::count());
    }

    public function test_each_teacher_validation_error_is_reported_in_vietnamese_and_input_is_kept(): void
    {
        Storage::fake('local');
        $text = UploadedFile::fake()->createWithContent('gia.png', 'day khong phai anh'); // đuôi .png nhưng nội dung là text
        // PNG hợp lệ nhưng đệm thêm ~6 MB (MIME thật vẫn là image/png, chỉ vượt giới hạn dung lượng)
        $big = UploadedFile::fake()->createWithContent('lon.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==').str_repeat("\0", 6 * 1024 * 1024));

        $cases = [
            'thiếu bio' => [['bio' => ''], 'bio', 'Vui lòng nhập giới thiệu bản thân.'],
            'bio ngắn' => [['bio' => 'ngan'], 'bio', 'Giới thiệu cần ít nhất 50 ký tự.'],
            'bio dài' => [['bio' => str_repeat('a', 1001)], 'bio', 'Giới thiệu tối đa 1000 ký tự.'],
            'thiếu kinh nghiệm' => [['experience' => ''], 'experience', 'Vui lòng nhập kinh nghiệm của bạn.'],
            'thiếu cv' => [['cv' => null], 'cv', 'Vui lòng tải lên ảnh CV.'],
            'cv sai MIME thật' => [['cv' => $text], 'cv', 'Ảnh CV chỉ chấp nhận JPG, PNG hoặc WebP.'],
            'cv quá lớn' => [['cv' => $big], 'cv', 'Ảnh CV tối đa 5 MB.'],
            'quá 5 bằng cấp' => [['credentials' => array_map(fn ($i) => $this->tinyPng("b$i.png"), range(1, 6))], 'credentials', 'Tối đa 5 ảnh bằng cấp, chứng chỉ.'],
            'bằng cấp sai MIME' => [['credentials' => [$text]], 'credentials.0', 'Ảnh bằng cấp, chứng chỉ chỉ chấp nhận JPG, PNG hoặc WebP.'],
        ];

        foreach ($cases as $label => [$over, $key, $message]) {
            $payload = $this->base(['email' => 'loi@example.com']) + $over + $this->teacherRegistrationFields();
            $payload = array_filter($payload, fn ($v) => $v !== null);

            $this->from('/register')->post('/register', $payload)
                ->assertRedirect('/register')
                ->assertSessionHasErrors([$key => $message]);
            $this->assertGuest("$label: không được tạo tài khoản");
            $this->assertDatabaseMissing('users', ['email' => 'loi@example.com']);
        }

        // Dữ liệu đã nhập được giữ lại qua old() (file thì không giữ được — đã có lời nhắc trên form)
        $this->from('/register')->post('/register', $this->base() + ['bio' => 'ngan', 'experience' => 'Dạy Toán lớp mười hai ở trung tâm.', 'cv' => $this->tinyPng()])
            ->assertSessionHasInput('experience', 'Dạy Toán lớp mười hai ở trung tâm.')
            ->assertSessionHasInput('full_name', 'Gia Sư Mới');
    }

    public function test_register_page_and_modal_have_multipart_teacher_section(): void
    {
        $this->get('/register?role=teacher')->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('name="bio"', false)->assertSee('name="experience"', false)
            ->assertSee('name="cv"', false)->assertSee('name="credentials[]"', false);

        $this->get('/')->assertOk()->assertSee('id="am-reg-bio"', false)->assertSee('id="am-reg-cv"', false);
    }

    public function test_validation_failure_stores_no_files(): void
    {
        Storage::fake('local');
        // email trùng => validate fail trước khi lưu file nào
        User::factory()->create(['email' => 'trung@example.com']);
        $this->register(['email' => 'trung@example.com'])->assertSessionHasErrors('email');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    // ------------------------------------------------------------------ Mail duyệt

    private function pendingTeacher(): \App\Models\TeacherProfile
    {
        return $this->makeTeacher(['review_status' => 'pending'], ['email' => 'chodu@example.com', 'full_name' => 'Cô Chờ Duyệt'])->teacherProfile;
    }

    public function test_approval_endpoint_sends_exactly_one_mail_and_not_on_repeat(): void
    {
        Mail::fake();
        $profile = $this->pendingTeacher();

        $this->as($this->admin)->postJson("/api/admin/teacher-approvals/{$profile->id}/approve")->assertOk();
        $this->as($this->admin)->postJson("/api/admin/teacher-approvals/{$profile->id}/approve")->assertStatus(409);

        Mail::assertSent(TeacherApprovedMail::class, 1);
        Mail::assertSent(TeacherApprovedMail::class, fn ($m) => $m->hasTo('chodu@example.com'));
    }

    public function test_status_change_via_management_update_sends_once_only_on_transition(): void
    {
        Mail::fake();
        $profile = $this->pendingTeacher();

        $this->as($this->admin)->putJson("/api/admin/teachers/{$profile->id}", ['review_status' => 'approved'])->assertOk();
        $this->as($this->admin)->putJson("/api/admin/teachers/{$profile->id}", ['review_status' => 'approved', 'bio' => 'Cập nhật'])->assertOk();
        Mail::assertSent(TeacherApprovedMail::class, 1);

        // rejected -> approved lại là một lần chuyển mới
        $this->as($this->admin)->putJson("/api/admin/teachers/{$profile->id}", ['review_status' => 'rejected', 'review_note' => 'Hồ sơ thiếu giấy tờ chứng minh'])->assertOk();
        Mail::assertSent(TeacherApprovedMail::class, 1);
        $this->as($this->admin)->putJson("/api/admin/teachers/{$profile->id}", ['review_status' => 'approved'])->assertOk();
        Mail::assertSent(TeacherApprovedMail::class, 2);
    }

    public function test_other_status_changes_do_not_send_the_approval_mail(): void
    {
        Mail::fake();
        $profile = $this->pendingTeacher();
        $this->as($this->admin)->postJson("/api/admin/teacher-approvals/{$profile->id}/reject", ['note' => 'Thiếu giấy tờ'])->assertOk();
        // Từ chối gửi mail TỪ CHỐI (Phần 4), tuyệt đối không gửi mail duyệt
        Mail::assertNotSent(TeacherApprovedMail::class);
        Mail::assertSent(\App\Mail\TeacherRejectedMail::class, 1);
    }

    public function test_mail_failure_does_not_break_approval(): void
    {
        $profile = $this->pendingTeacher();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));

        $this->as($this->admin)->postJson("/api/admin/teacher-approvals/{$profile->id}/approve")->assertOk();

        $this->assertSame('approved', $profile->fresh()->review_status);
        $this->assertTrue(Notification::where('user_id', $profile->user_id)->where('type', 'teacher.profile_approved')->exists());
    }

    public function test_approval_mail_content_is_vietnamese_with_login_button(): void
    {
        $profile = $this->pendingTeacher();
        $html = (new TeacherApprovedMail($profile->user))->render();

        $this->assertStringContainsString('Chúc mừng Cô Chờ Duyệt', $html);
        $this->assertStringContainsString('đã được quản trị viên', $html);
        $this->assertStringContainsString('Đăng nhập', $html);
        $this->assertStringContainsString(route('login'), $html);
        $this->assertStringContainsString('Đăng ký môn dạy', $html);
    }
}
