<?php

namespace Tests\Feature;

use App\Models\Course;
use Tests\TestCase;

/** Quy trình duyệt khóa học + danh sách toàn bộ khóa học (phân trang 10, tìm kiếm, lọc) + giám sát. */
class CourseApprovalTest extends TestCase
{
    private function draft($teacher, string $subject = 'Toán nâng cao'): string
    {
        return $this->as($teacher)->postJson('/api/courses', ['subject' => $subject, 'num_live_sessions' => 2])->assertCreated()->json('id');
    }

    public function test_teacher_submits_but_cannot_self_publish_or_self_approve(): void
    {
        $t = $this->makeTeacher();
        $id = $this->draft($t);

        $this->as($t)->postJson("/api/courses/$id/publish")->assertOk()->assertJsonPath('status', 'draft')->assertJsonPath('approval_status', 'pending');
        $this->as($t)->postJson("/api/courses/$id/publish")->assertStatus(409); // gửi lặp
        $this->assertSame('draft', Course::find($id)->status);

        // Không có đường nào để gia sư tự duyệt / tự đổi status
        $this->as($t)->postJson("/api/admin/courses/$id/approve")->assertStatus(403);
        $this->as($t)->postJson("/api/admin/courses/$id/reject", ['reason' => 'tự từ chối'])->assertStatus(403);
        $this->as($t)->putJson("/api/courses/$id", ['status' => 'published', 'approval_status' => 'approved', 'subject' => 'Đổi tên'])->assertStatus(409); // đang chờ duyệt: khóa sửa
        $this->assertSame('draft', Course::find($id)->status);
        $this->asGuest()->getJson("/api/courses/$id")->assertStatus(404);
    }

    public function test_admin_approves_and_course_becomes_public(): void
    {
        $t = $this->makeTeacher();
        $id = $this->draft($t);
        $this->as($t)->postJson("/api/courses/$id/publish")->assertOk();

        $this->as($this->admin)->postJson("/api/admin/courses/$id/approve")->assertOk()->assertJsonPath('status', 'published')->assertJsonPath('approval_status', 'approved');
        $c = Course::find($id);
        $this->assertSame($this->admin->id, $c->reviewed_by);
        $this->assertNotNull($c->reviewed_at);
        $this->asGuest()->getJson("/api/courses/$id")->assertOk();

        $this->as($this->admin)->postJson("/api/admin/courses/$id/approve")->assertStatus(409);                       // duyệt lặp
        $this->as($this->admin)->postJson("/api/admin/courses/$id/reject", ['reason' => 'Muộn rồi nhé'])->assertStatus(409); // sai bước
        $this->assertDatabaseHas('notifications', ['user_id' => $t->id, 'type' => 'teacher.course_approved']);
    }

    public function test_admin_rejects_with_reason_and_teacher_can_fix_and_resubmit(): void
    {
        $t = $this->makeTeacher();
        $id = $this->draft($t);
        $this->as($t)->postJson("/api/courses/$id/publish")->assertOk();

        $this->as($this->admin)->postJson("/api/admin/courses/$id/reject", [])->assertStatus(422);              // bắt buộc lý do
        $this->as($this->admin)->postJson("/api/admin/courses/$id/reject", ['reason' => 'abc'])->assertStatus(422);
        $this->as($this->admin)->postJson("/api/admin/courses/$id/reject", ['reason' => 'Mô tả chưa rõ ràng'])->assertOk()->assertJsonPath('approval_status', 'rejected');
        $this->assertSame('draft', Course::find($id)->status);

        $this->actingAs($t)->get(route('teacher.courses.show', $id))->assertOk()->assertSee('Mô tả chưa rõ ràng')->assertSee('Gửi duyệt lại');
        $this->asGuest();

        // Sửa được khi bị từ chối, rồi gửi duyệt lại
        $this->as($t)->putJson("/api/courses/$id", ['description' => 'Mô tả đã rõ ràng hơn'])->assertOk();
        $this->as($t)->postJson("/api/courses/$id/publish")->assertOk()->assertJsonPath('approval_status', 'pending')->assertJsonPath('rejection_reason', null);
        $this->as($this->admin)->postJson("/api/admin/courses/$id/approve")->assertOk();
    }

    public function test_cannot_approve_when_teacher_profile_not_approved_or_schedule_started(): void
    {
        $t = $this->makeTeacher();
        $id = $this->draft($t);
        $this->as($t)->postJson("/api/courses/$id/publish")->assertOk();

        $t->teacherProfile->update(['review_status' => 'rejected']);
        $this->as($this->admin)->postJson("/api/admin/courses/$id/approve")->assertStatus(409);
        $t->teacherProfile->update(['review_status' => 'approved']);

        Course::find($id)->sessions()->update(['scheduled_at' => now()->subDay()]);
        $this->as($this->admin)->postJson("/api/admin/courses/$id/approve")->assertStatus(409);
        $this->assertSame('pending', Course::find($id)->approval_status);
    }

    public function test_admin_course_list_paginates_10_searches_and_filters(): void
    {
        $t = $this->makeTeacher();
        foreach (range(1, 12) as $i) {
            $this->makeCourse($t, 1, ['subject' => $i === 5 ? 'Hóa học đặc biệt' : "Môn số $i"]);
        }
        $draft = $this->makeCourse($t, 1, ['subject' => 'Bản nháp A', 'status' => 'draft']);
        $pending = $this->makeCourse($t, 1, ['subject' => 'Chờ duyệt B', 'status' => 'draft', 'approval_status' => 'pending']);

        $p1 = $this->as($this->admin)->getJson('/api/admin/courses?per_page=100')->assertOk(); // per_page client bị bỏ qua
        $this->assertCount(10, $p1->json('data'));
        $this->assertSame(14, $p1->json('total'));
        $this->assertSame(2, $p1->json('last_page'));
        $this->assertCount(4, $this->as($this->admin)->getJson('/api/admin/courses?page=2')->json('data'));

        $this->as($this->admin)->getJson('/api/admin/courses?q=đặc biệt')->assertJsonPath('total', 1);
        $this->as($this->admin)->getJson('/api/admin/courses?status=pending_approval')->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $pending->id);
        $this->as($this->admin)->getJson('/api/admin/courses?status=draft')->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $draft->id);
        $this->as($this->admin)->getJson('/api/admin/courses?status=published')->assertJsonPath('total', 12);
        $this->as($this->admin)->getJson('/api/admin/courses?status=bogus')->assertStatus(422);

        $this->as($this->admin)->getJson("/api/admin/courses/{$pending->id}")->assertOk()->assertJsonPath('review_state', 'pending_approval')->assertJsonStructure(['teacher' => ['user'], 'sessions']);

        foreach ([$this->makeStudent(), $this->makeTeacher()] as $u) {
            $this->as($u)->getJson('/api/admin/courses')->assertStatus(403);
            $this->as($u)->postJson("/api/admin/courses/{$pending->id}/approve")->assertStatus(403);
        }
    }

    public function test_monitor_summary_has_real_counts_and_old_endpoints_still_work(): void
    {
        $t = $this->makeTeacher();
        $this->makeCourse($t, 1);
        $this->makeCourse($t, 1, ['status' => 'draft', 'approval_status' => 'pending']);
        $this->makeCourse($t, 1, ['status' => 'draft']);
        $this->as($t->fresh());

        $this->as($this->admin)->getJson('/api/admin/monitor/summary')->assertOk()
            ->assertJsonPath('total_courses', 3)->assertJsonPath('open_courses', 1)->assertJsonPath('pending_courses', 1)
            ->assertJsonStructure(['abandoned_courses', 'pending_teachers', 'pending_posts', 'pending_achievements']);
        $this->as($this->admin)->getJson('/api/admin/monitor/abandoned-courses')->assertOk();
        $this->as($this->admin)->getJson('/api/admin/monitor/abandoned-enrollments')->assertOk();
    }

    public function test_approval_pages_render_for_admin(): void
    {
        foreach (['/admin/monitor', '/admin/approvals'] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('course-detail-modal', false);
        }
    }

    public function test_duplicate_post_and_teacher_moderation_is_rejected(): void
    {
        $s = $this->makeStudent();
        $id = $this->as($s)->postJson('/api/community/posts', ['content' => 'Bài chờ duyệt'])->json('id');
        $this->as($this->admin)->postJson("/api/admin/posts/$id/approve")->assertOk();
        $this->as($this->admin)->postJson("/api/admin/posts/$id/approve")->assertStatus(409);
        $this->as($this->admin)->postJson("/api/admin/posts/$id/reject")->assertOk();
        $this->as($this->admin)->postJson("/api/admin/posts/$id/reject")->assertStatus(409);
    }
}
