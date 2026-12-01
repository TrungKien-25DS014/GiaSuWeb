<?php

namespace Tests\Feature;

use App\Models\CourseSession;
use Tests\TestCase;

class CourseSessionCreationTest extends TestCase
{
    public function test_teacher_can_append_a_session_to_a_course_with_enrolled_students(): void
    {
        $teacher = $this->makeTeacher();
        $course = $this->makeCourse($teacher, 2);
        $this->enrollActive($this->makeStudent(), $course);

        $this->as($teacher)->get(route('teacher.courses.show', ['course' => $course->id]))
            ->assertOk()
            ->assertSee('Tạo buổi live')
            ->assertSee('course-detail__create-session-toggle', false)
            ->assertSee('name="scheduled_at"', false)
            ->assertSee('method="POST"', false);

        $response = $this->as($teacher)->postJson("/api/courses/{$course->id}/sessions", [
            'scheduled_at' => now()->addDays(21)->toDateTimeString(),
            'title' => 'Ôn tập cuối kỳ',
        ])->assertCreated()
            ->assertJsonPath('session_no', 3)
            ->assertJsonPath('title', 'Ôn tập cuối kỳ')
            ->assertJsonPath('status', 'scheduled');

        $this->assertSame(3, $course->fresh()->num_live_sessions);
        $this->assertDatabaseHas('course_sessions', [
            'id' => $response->json('id'),
            'course_id' => $course->id,
            'session_no' => 3,
            'title' => 'Ôn tập cuối kỳ',
        ]);
    }

    public function test_only_the_course_owner_can_append_a_session(): void
    {
        $owner = $this->makeTeacher();
        $otherTeacher = $this->makeTeacher();
        $course = $this->makeCourse($owner);

        $this->as($otherTeacher)->postJson("/api/courses/{$course->id}/sessions", [
            'scheduled_at' => now()->addDays(10)->toDateTimeString(),
        ])->assertForbidden();
    }

    public function test_html_form_submission_creates_the_session_without_javascript(): void
    {
        $teacher = $this->makeTeacher();
        $course = $this->makeCourse($teacher, 2);

        $this->as($teacher)->post(route('teacher.courses.sessions.store', ['course' => $course->id]), [
            'scheduled_at' => now()->addDays(14)->format('Y-m-d\TH:i'),
            'title' => 'Buổi bổ sung',
        ])->assertRedirect(route('teacher.courses.show', ['course' => $course->id]));

        $this->assertDatabaseHas('course_sessions', [
            'course_id' => $course->id,
            'session_no' => 3,
            'title' => 'Buổi bổ sung',
        ]);
    }

    public function test_appended_session_requires_a_future_date_and_respects_the_course_limit(): void
    {
        $teacher = $this->makeTeacher();
        $course = $this->makeCourse($teacher, 2);

        $this->as($teacher)->postJson("/api/courses/{$course->id}/sessions", [
            'scheduled_at' => now()->subMinute()->toDateTimeString(),
        ])->assertUnprocessable();

        $fullCourse = $this->makeCourse($teacher, 100);
        $this->as($teacher)->postJson("/api/courses/{$fullCourse->id}/sessions", [
            'scheduled_at' => now()->addDays(200)->toDateTimeString(),
        ])->assertStatus(409);

        $this->assertSame(0, CourseSession::where('course_id', $fullCourse->id)->where('session_no', 101)->count());
    }
}
