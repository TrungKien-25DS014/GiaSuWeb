<?php

namespace Tests\Feature;

use App\Mail\TeacherApprovedMail;
use App\Mail\TeacherRejectedMail;
use App\Models\Notification;
use App\Models\TeacherDocument;
use App\Models\TeacherProfile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Phần 4 / R1 + R2: duyệt hồ sơ gia sư (card chi tiết, từ chối kèm lý do, email) và số liệu "Việc cần làm". */
class Phase4TeacherReviewTest extends TestCase
{
    private function pendingTeacher(array $profile = []): TeacherProfile
    {
        return $this->makeTeacher(array_merge(['review_status' => 'pending'], $profile), ['email' => 'chodu@example.com', 'full_name' => 'Cô Chờ Duyệt', 'phone' => '0909000111', 'birth_year' => 1990])->teacherProfile;
    }

    public function test_index_returns_every_field_the_review_card_needs(): void
    {
        $profile = $this->pendingTeacher(['bio' => 'Giới thiệu bản thân', 'experience' => 'Dạy Toán 3 năm tại trung tâm', 'experience_years' => 3, 'subjects' => 'Toán', 'review_note' => 'Lần trước thiếu CCCD']);
        TeacherDocument::create([
            'teacher_id' => $profile->id, 'type' => 'certificate', 'original_name' => 'ielts.png', 'path' => 'x/ielts.png', 'mime_type' => 'image/png', 'size' => 10,
            'ocr_text' => '{"topic":"IELTS","score":"7.5"}',
        ]);

        $row = $this->as($this->admin)->getJson('/api/admin/teacher-approvals')->assertOk()->json('data.0');

        $this->assertSame('chodu@example.com', $row['user']['email']);
        $this->assertSame('0909000111', $row['user']['phone']);
        $this->assertSame(1990, $row['user']['birth_year']);
        $this->assertSame('Giới thiệu bản thân', $row['bio']);
        $this->assertSame('Dạy Toán 3 năm tại trung tâm', $row['experience']);
        $this->assertSame('Lần trước thiếu CCCD', $row['review_note']);
        $this->assertNotEmpty($row['created_at']);
        $doc = $row['documents'][0];
        $this->assertSame('certificate', $doc['type']);
        $this->assertSame('pending', $doc['review_status']);
        $this->assertStringContainsString('IELTS', (string) $doc['ocr_text']);
        $this->assertNotEmpty($doc['url']); // URL có chữ ký, không phải đường dẫn file công khai
        $this->assertStringContainsString('signature=', $doc['url']);
    }

    public function test_reject_requires_a_reason_of_at_least_10_characters(): void
    {
        Mail::fake();
        $p = $this->pendingTeacher();

        $this->as($this->admin)->postJson("/api/admin/teacher-approvals/{$p->id}/reject")->assertStatus(422);
        $this->as($this->admin)->postJson("/api/admin/teacher-approvals/{$p->id}/reject", ['note' => 'ngắn'])->assertStatus(422);
        $this->as($this->admin)->postJson("/api/admin/teacher-approvals/{$p->id}/reject", ['note' => '   chín ký tự   '])->assertStatus(422); // 9 ký tự sau khi cắt khoảng trắng
        $this->as($this->admin)->postJson("/api/admin/teacher-approvals/{$p->id}/reject", ['note' => str_repeat('a', 1001)])->assertStatus(422);

        $this->assertSame('pending', $p->fresh()->review_status);
        Mail::assertNothingSent();
    }

    public function test_reject_saves_reason_notifies_and_sends_exactly_one_mail(): void
    {
        Mail::fake();
        $p = $this->pendingTeacher();
        $reason = 'Ảnh CCCD không rõ, vui lòng chụp lại.';

        $this->as($this->admin)->postJson("/api/admin/teacher-approvals/{$p->id}/reject", ['note' => $reason])
            ->assertOk()->assertJsonPath('review_status', 'rejected')->assertJsonPath('review_note', $reason);

        $this->assertSame('rejected', $p->fresh()->review_status);
        $this->assertSame($reason, $p->fresh()->review_note);
        $this->assertTrue(Notification::where('user_id', $p->user_id)->where('type', 'teacher.profile_rejected')->exists());
        Mail::assertSent(TeacherRejectedMail::class, 1);
        Mail::assertSent(TeacherRejectedMail::class, fn ($m) => $m->hasTo('chodu@example.com') && $m->reason === $reason);

        // Bấm lại: 409 và KHÔNG gửi thêm email
        $this->as($this->admin)->postJson("/api/admin/teacher-approvals/{$p->id}/reject", ['note' => $reason])->assertStatus(409);
        Mail::assertSent(TeacherRejectedMail::class, 1);
        Mail::assertNotSent(TeacherApprovedMail::class);
    }

    public function test_mail_failure_does_not_break_rejection(): void
    {
        $p = $this->pendingTeacher();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));

        $this->as($this->admin)->postJson("/api/admin/teacher-approvals/{$p->id}/reject", ['note' => 'Thiếu bằng cấp chứng minh'])->assertOk();

        $this->assertSame('rejected', $p->fresh()->review_status);
        $this->assertTrue(Notification::where('user_id', $p->user_id)->where('type', 'teacher.profile_rejected')->exists());
    }

    public function test_rejection_mail_is_vietnamese_shows_reason_and_escapes_html(): void
    {
        $p = $this->pendingTeacher();
        $html = (new TeacherRejectedMail($p->user, "Thiếu <b>bằng</b>\nvà CCCD"))->render();

        $this->assertStringContainsString('Cô Chờ Duyệt', $html);
        $this->assertStringContainsString('chưa được quản trị viên duyệt', $html);
        $this->assertStringContainsString('Lý do', $html);
        $this->assertStringContainsString('&lt;b&gt;bằng&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>bằng</b>', $html);
        $this->assertStringContainsString('<br', $html); // xuống dòng của lý do được giữ
    }

    public function test_approve_after_reject_clears_note_and_sends_approval_mail_once(): void
    {
        Mail::fake();
        $p = $this->pendingTeacher();
        $this->as($this->admin)->postJson("/api/admin/teacher-approvals/{$p->id}/reject", ['note' => 'Thiếu giấy tờ chứng minh'])->assertOk();
        $this->as($this->admin)->postJson("/api/admin/teacher-approvals/{$p->id}/approve")->assertOk();
        $this->as($this->admin)->postJson("/api/admin/teacher-approvals/{$p->id}/approve")->assertStatus(409);

        $this->assertNull($p->fresh()->review_note);
        Mail::assertSent(TeacherApprovedMail::class, 1);
        Mail::assertSent(TeacherRejectedMail::class, 1);
    }

    public function test_management_update_path_is_consistent_with_approval_path(): void
    {
        Mail::fake();
        $p = $this->pendingTeacher();

        // Từ chối qua Quản lý gia sư: bắt buộc có lý do, thiếu thì 422 và không đổi gì
        $this->as($this->admin)->putJson("/api/admin/teachers/{$p->id}", ['review_status' => 'rejected'])->assertStatus(422)->assertJsonValidationErrors('review_note');
        $this->as($this->admin)->putJson("/api/admin/teachers/{$p->id}", ['review_status' => 'rejected', 'review_note' => 'quá ngắn'])->assertStatus(422);
        $this->assertSame('pending', $p->fresh()->review_status);
        Mail::assertNothingSent();

        $this->as($this->admin)->putJson("/api/admin/teachers/{$p->id}", ['review_status' => 'rejected', 'review_note' => 'Hồ sơ thiếu bằng cấp liên quan'])->assertOk();
        Mail::assertSent(TeacherRejectedMail::class, 1);

        // Lưu lại cùng trạng thái (đã rejected) không gửi lặp, không đòi lý do mới
        $this->as($this->admin)->putJson("/api/admin/teachers/{$p->id}", ['review_status' => 'rejected', 'bio' => 'Sửa mô tả'])->assertOk();
        Mail::assertSent(TeacherRejectedMail::class, 1);

        $this->as($this->admin)->putJson("/api/admin/teachers/{$p->id}", ['review_status' => 'approved'])->assertOk();
        Mail::assertSent(TeacherApprovedMail::class, 1);
        $this->assertNull($p->fresh()->review_note);
    }

    public function test_summary_counts_drop_after_processing_and_keep_the_same_json_shape(): void
    {
        Mail::fake();
        $a = $this->pendingTeacher();
        $b = $this->makeTeacher(['review_status' => 'pending'], ['email' => 'b@example.com'])->teacherProfile;

        $before = $this->as($this->admin)->getJson('/api/admin/monitor/summary')->assertOk();
        $this->assertSame(2, $before->json('pending_teachers'));
        foreach (['pending_courses', 'pending_posts', 'pending_achievements', 'abandoned_courses'] as $key) {
            $this->assertArrayHasKey($key, $before->json()); // hình dạng JSON không đổi
        }

        $this->as($this->admin)->postJson("/api/admin/teacher-approvals/{$a->id}/approve")->assertOk();
        $this->as($this->admin)->postJson("/api/admin/teacher-approvals/{$b->id}/reject", ['note' => 'Thiếu bằng cấp chứng minh'])->assertOk();

        $this->as($this->admin)->getJson('/api/admin/monitor/summary')->assertOk()->assertJsonPath('pending_teachers', 0);
    }

    public function test_admin_home_page_ships_the_resilient_todo_script(): void
    {
        $html = $this->actingAs($this->admin)->get('/admin')->assertOk()->getContent();
        $this->assertStringContainsString('todo-grid', $html);
        $this->assertStringContainsString('js/admin-home.js', $html);
        $this->assertStringContainsString('css/admin-home.css', $html);
        foreach (['pending-grid', 'summary-grid', 'user-chart', 'subject-chart', 'review-list', 'activity-list', 'featured-teachers', 'performance-list'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }

        $js = file_get_contents(public_path('js/admin-home.js'));
        $this->assertStringContainsString('data-retry', $js);        // nút Thử lại khi lỗi
        $this->assertStringContainsString('Đã xử lý hết', $js);       // trạng thái hết việc
        $this->assertStringContainsString('pageshow', $js);          // làm mới khi quay lại trang
    }

    public function test_approvals_page_loads_review_modal_without_window_prompt(): void
    {
        $html = $this->actingAs($this->admin)->get('/admin/approvals')->assertOk()->getContent();
        $this->assertStringContainsString('id="tr-modal"', $html);
        $this->assertStringContainsString('id="tr-reject-reason"', $html);
        $this->assertStringContainsString('id="approval-tabs"', $html);
        $this->assertStringContainsString('id="approval-list"', $html);
        $this->assertStringContainsString('id="total-pending"', $html);
        $this->assertStringContainsString('admin-approvals.css', $html);
        foreach (['teachers', 'posts', 'courses', 'achievements'] as $tab) {
            $this->assertStringContainsString('data-tab="'.$tab.'"', $html);
            $this->assertStringContainsString('data-count="'.$tab.'"', $html);
        }
        $this->assertStringContainsString('js/admin-teacher-review.js', $html);
        $this->assertStringNotContainsString('window.prompt', file_get_contents(public_path('js/admin-approvals.js')));
        $this->assertStringNotContainsString('prompt(', file_get_contents(public_path('js/admin-teacher-review.js')));
    }
}
