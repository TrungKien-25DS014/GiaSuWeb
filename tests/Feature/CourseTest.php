<?php

namespace Tests\Feature;

use Tests\TestCase;

class CourseTest extends TestCase
{
    public function test_teacher_creates_course_with_default_weekly_schedule_and_no_price(): void
    {
        $teacher = $this->makeTeacher();

        $res = $this->as($teacher)->postJson('/api/courses', [
            'subject' => 'Vật lý 11', 'description' => 'abc', 'num_live_sessions' => 5, 'max_students' => 12,
        ])->assertCreated();

        $res->assertJsonPath('status', 'draft')->assertJsonMissingPath('price')->assertJsonMissingPath('admin_amount');
        $this->assertCount(5, $res->json('sessions'));
    }

    public function test_course_creation_accepts_explicit_schedule_and_validates_count(): void
    {
        $teacher = $this->makeTeacher();
        $slots = fn ($n) => collect(range(1, $n))->map(fn ($i) => ['scheduled_at' => now()->addDays($i * 3)->toDateTimeString(), 'title' => "Buổi $i"])->all();

        $this->as($teacher)->postJson('/api/courses', [
            'subject' => 'Hóa', 'num_live_sessions' => 3, 'sessions' => $slots(2),
        ])->assertStatus(422);

        $this->as($teacher)->postJson('/api/courses', [
            'subject' => 'Hóa', 'num_live_sessions' => 3, 'sessions' => $slots(3),
        ])->assertCreated()->assertJsonPath('sessions.0.title', 'Buổi 1');
    }

    public function test_only_approved_teacher_can_create_or_publish(): void
    {
        $payload = ['subject' => 'Toán', 'num_live_sessions' => 2];

        $pending = $this->makeTeacher(['review_status' => 'pending']);
        $this->as($pending)->postJson('/api/courses', $payload)->assertStatus(403);

        $approved = $this->makeTeacher();
        $this->as($approved)->postJson('/api/courses', $payload)->assertCreated();
    }

    public function test_validation_of_sessions(): void
    {
        $teacher = $this->makeTeacher();

        foreach ([['num_live_sessions' => 0], ['num_live_sessions' => 1000], ['num_live_sessions' => 'abc']] as $bad) {
            $this->as($teacher)->postJson('/api/courses', array_merge(['subject' => 'T', 'num_live_sessions' => 2], $bad))
                ->assertStatus(422);
        }
    }

    public function test_publish_flow_and_unpublish(): void
    {
        $teacher = $this->makeTeacher();
        $id = $this->as($teacher)->postJson('/api/courses', ['subject' => 'Toán', 'num_live_sessions' => 2])->json('id');

        $this->asGuest()->getJson("/api/courses/$id")->assertStatus(404); // nháp: công khai không thấy
        $this->as($teacher)->getJson("/api/courses/$id")->assertOk(); // chủ khóa thấy

        // Gia sư chỉ GỬI DUYỆT: khóa vẫn là nháp, công khai chưa thấy
        $this->as($teacher)->postJson("/api/courses/$id/publish")->assertOk()->assertJsonPath('status', 'draft')->assertJsonPath('approval_status', 'pending');
        $this->asGuest()->getJson("/api/courses/$id")->assertStatus(404);
        $this->as($teacher)->postJson("/api/courses/$id/publish")->assertStatus(409); // gửi lặp

        $this->as($this->admin)->postJson("/api/admin/courses/$id/approve")->assertOk()->assertJsonPath('status', 'published');
        $this->asGuest()->getJson("/api/courses/$id")->assertOk();
        $this->as($teacher)->postJson("/api/courses/$id/unpublish")->assertOk()->assertJsonPath('status', 'draft')->assertJsonPath('approval_status', 'none');
    }

    public function test_other_teacher_cannot_modify_course(): void
    {
        $owner = $this->makeTeacher();
        $other = $this->makeTeacher();
        $course = $this->makeCourse($owner, attrs: ['status' => 'draft']);

        $this->as($other)->putJson("/api/courses/{$course->id}", ['subject' => 'Hack'])->assertStatus(403);
        $this->as($other)->postJson("/api/courses/{$course->id}/publish")->assertStatus(403);
        $this->as($other)->postJson("/api/courses/{$course->id}/materials", ['type' => 'document', 'file_url' => 'https://a.com/x.pdf'])->assertStatus(403);
    }

    public function test_update_rules_before_and_after_enrollment(): void
    {
        $teacher = $this->makeTeacher();
        $course = $this->makeCourse($teacher, attrs: ['status' => 'draft']);

        // Chưa có ai đăng ký: đổi số buổi => tạo lại lịch
        $res = $this->as($teacher)->putJson("/api/courses/{$course->id}", ['num_live_sessions' => 3])->assertOk();
        $this->assertCount(3, $res->json('sessions'));

        // Có học sinh: chỉ còn sửa mô tả, không cho đổi số buổi / lịch
        // Khóa đã được Admin duyệt (quy trình duyệt được kiểm thử riêng trong CourseApprovalTest)
        $course->update(['status' => 'published', 'approval_status' => 'approved']);
        $this->registerAs($this->makeStudent(), $course->fresh());
        $this->as($teacher)->putJson("/api/courses/{$course->id}", ['num_live_sessions' => 0])->assertStatus(422);
        $this->as($teacher)->putJson("/api/courses/{$course->id}", ['num_live_sessions' => 6])->assertStatus(409);
        $this->as($teacher)->putJson("/api/courses/{$course->id}", ['description' => 'Mô tả mới'])->assertOk()->assertJsonPath('description', 'Mô tả mới');
    }

    public function test_public_listing_hides_drafts_suspended_and_unapproved_teachers_and_never_leaks_private_data(): void
    {
        $good = $this->makeTeacher(userAttrs: ['email' => 'secret-teacher@example.com', 'phone' => '0999999999']);
        $this->makeCourse($good, attrs: ['subject' => 'Toán công khai']);
        $this->makeCourse($good, attrs: ['subject' => 'Bản nháp', 'status' => 'draft']);
        $this->makeCourse($this->makeTeacher(userAttrs: ['status' => 'suspended']), attrs: ['subject' => 'GS bị khóa']);
        $this->makeCourse($this->makeTeacher(['review_status' => 'pending']), attrs: ['subject' => 'GS chưa duyệt']);

        $res = $this->getJson('/api/courses')->assertOk();
        $subjects = collect($res->json('data'))->pluck('subject')->all();
        $this->assertSame(['Toán công khai'], $subjects);

        $body = $res->getContent();
        foreach (['secret-teacher@example.com', '0999999999', 'bank_account', 'password'] as $leak) {
            $this->assertStringNotContainsString($leak, $body, "Không được lộ: {$leak}");
        }
    }

    public function test_listing_filters_sorting_and_seats_left(): void
    {
        $t = $this->makeTeacher(['rating_avg_month' => 4.9]);
        $cheap = $this->makeCourse($t, 2, ['subject' => 'Anh văn', 'max_students' => 2]);
        $this->makeCourse($this->makeTeacher(['rating_avg_month' => 3.0]), 2, ['subject' => 'Toán nâng cao']);

        $this->getJson('/api/courses?subject=Anh')->assertJsonCount(1, 'data');
        $this->getJson('/api/courses?sort=rating')->assertJsonPath('data.0.subject', 'Anh văn');
        $this->getJson('/api/courses?sort=hack')->assertStatus(422);

        $this->registerAs($this->makeStudent(), $cheap);
        $this->getJson("/api/courses/{$cheap->id}")->assertJsonPath('seats_left', 1);
    }

    public function test_course_detail_never_exposes_material_urls_publicly(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $course->materials()->create(['type' => 'video', 'title' => 'Bài 1', 'file_url' => 'https://cdn.example.com/paid-video.mp4']);
        $course->materials()->create(['type' => 'document', 'title' => 'Đề', 'file_path' => 'courses/x/secret.pdf', 'original_name' => 'secret.pdf']);

        $res = $this->getJson("/api/courses/{$course->id}")->assertOk();
        $this->assertCount(2, $res->json('materials'));
        $this->assertStringNotContainsString('paid-video.mp4', $res->getContent());
        $this->assertStringNotContainsString('courses/x/secret.pdf', $res->getContent());
    }

    public function test_teacher_my_courses_and_upcoming_sessions(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $this->enrollActive($this->makeStudent(), $course);

        $this->as($t)->getJson('/api/teacher/courses')->assertOk()->assertJsonPath('data.0.active_count', 1);
        $up = $this->as($t)->getJson('/api/teacher/sessions/upcoming')->assertOk();
        $this->assertCount(5, $up->json());
        $this->assertSame(1, $up->json('0.active_students'));
    }

    public function test_session_reschedule_rules(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $session = $course->sessions->first();

        $new = now()->addDays(20)->toDateTimeString();
        $this->as($t)->patchJson("/api/course-sessions/{$session->id}", ['scheduled_at' => $new, 'title' => 'Đổi giờ'])->assertOk()->assertJsonPath('title', 'Đổi giờ');
        $this->as($t)->patchJson("/api/course-sessions/{$session->id}", ['scheduled_at' => now()->subDay()->toDateTimeString()])->assertStatus(422);
        $this->as($this->makeTeacher())->patchJson("/api/course-sessions/{$session->id}", ['title' => 'x'])->assertStatus(403);

        $session->update(['status' => 'completed']);
        $this->as($t)->patchJson("/api/course-sessions/{$session->id}", ['title' => 'x'])->assertStatus(409);
    }
}
