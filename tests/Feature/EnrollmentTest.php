<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use Tests\TestCase;

/** Luồng đăng ký khóa học: học sinh đăng ký -> gia sư xác nhận / từ chối (không còn thanh toán). */
class EnrollmentTest extends TestCase
{
    public function test_student_registers_and_teacher_is_notified(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $student = $this->makeStudent();

        $res = $this->as($student)->postJson('/api/enrollments', ['course_id' => $course->id])->assertCreated();
        $this->assertSame('pending_confirmation', Enrollment::find($res->json('id'))->status);
        $this->assertDatabaseHas('notifications', ['user_id' => $t->id, 'type' => 'teacher.enrollment_pending']);

        $this->as($t)->getJson('/api/enrollments/pending')->assertOk()->assertJsonPath('total', 1);
    }

    public function test_only_students_can_register_and_no_duplicates(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $student = $this->makeStudent();

        $this->as($t)->postJson('/api/enrollments', ['course_id' => $course->id])->assertStatus(403);
        $this->asGuest()->postJson('/api/enrollments', ['course_id' => $course->id])->assertStatus(401);
        $this->as($student)->postJson('/api/enrollments', ['course_id' => 'abc'])->assertStatus(422);

        $this->as($student)->postJson('/api/enrollments', ['course_id' => $course->id])->assertCreated();
        $this->as($student)->postJson('/api/enrollments', ['course_id' => $course->id])->assertStatus(409);
    }

    public function test_cannot_register_for_draft_full_or_started_course(): void
    {
        $t = $this->makeTeacher();
        $student = $this->makeStudent();

        $draft = $this->makeCourse($t, attrs: ['status' => 'draft']);
        $this->as($student)->postJson('/api/enrollments', ['course_id' => $draft->id])->assertStatus(409);

        $full = $this->makeCourse($t, 2, ['max_students' => 1]);
        $this->registerAs($this->makeStudent(), $full);
        $this->as($student)->postJson('/api/enrollments', ['course_id' => $full->id])->assertStatus(409);

        $started = $this->makeCourse($t, 2, [], -1);
        $this->as($student)->postJson('/api/enrollments', ['course_id' => $started->id])->assertStatus(409);
    }

    public function test_teacher_confirms_and_student_is_notified(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $student = $this->makeStudent();
        $e = $this->registerAs($student, $course);

        $this->as($this->makeTeacher())->postJson("/api/enrollments/{$e->id}/confirm")->assertStatus(403);
        $this->as($t)->postJson("/api/enrollments/{$e->id}/confirm")->assertOk()->assertJsonPath('status', 'active');
        $this->as($t)->postJson("/api/enrollments/{$e->id}/confirm")->assertStatus(409);
        $this->assertDatabaseHas('notifications', ['user_id' => $student->id, 'type' => 'student.enrollment_confirmed']);

        $this->as($student)->getJson('/api/my-courses')->assertOk()->assertJsonPath('0.status', 'active');
    }

    public function test_teacher_rejects_and_student_can_register_again(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $student = $this->makeStudent();
        $e = $this->registerAs($student, $course);

        $this->as($t)->postJson("/api/enrollments/{$e->id}/reject")->assertOk()->assertJsonPath('status', 'rejected');
        $this->assertDatabaseHas('notifications', ['user_id' => $student->id, 'type' => 'student.enrollment_rejected']);

        $this->as($student)->postJson('/api/enrollments', ['course_id' => $course->id])->assertCreated();
    }

    public function test_stale_pending_enrollments_are_rejected_once_course_started(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $e = $this->registerAs($this->makeStudent(), $course);

        $this->artisan('schedule:expire-stale-enrollments')->assertSuccessful();
        $this->assertSame('pending_confirmation', $e->fresh()->status);

        $this->travelTo($course->sessions->first()->scheduled_at->copy()->addMinutes(1));
        $this->artisan('schedule:expire-stale-enrollments')->assertSuccessful();
        $this->assertSame('rejected', $e->fresh()->status);
    }

    public function test_removed_payment_endpoints_are_gone(): void
    {
        $student = $this->makeStudent();
        $t = $this->makeTeacher();

        $this->as($student)->postJson('/api/payments/qr/create', [])->assertStatus(404);
        $this->as($t)->getJson('/api/wallet/me')->assertStatus(404);
        $this->as($t)->postJson('/api/wallet/withdraw', [])->assertStatus(404);
        $this->as($this->admin)->getJson('/api/admin/settlement/pending')->assertStatus(404);
        $this->as($this->admin)->getJson('/api/admin/payments')->assertStatus(404);
        $this->as($this->admin)->getJson('/api/admin/refunds')->assertStatus(404);
    }
}
