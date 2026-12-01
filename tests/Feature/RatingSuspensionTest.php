<?php

namespace Tests\Feature;

use App\Models\CourseSession;
use App\Models\Enrollment;
use App\Models\TeacherRating;
use Tests\TestCase;

class RatingSuspensionTest extends TestCase
{
    private function completedSession($course, int $sessionNo = 1): CourseSession
    {
        return CourseSession::create([
            'course_id' => $course->id,
            'session_no' => $sessionNo,
            'title' => 'Buổi đánh giá',
            'scheduled_at' => now()->subHour(),
            'status' => 'completed',
            'duration_minutes' => 120,
        ]);
    }

    public function test_ratings_accumulate_and_never_reset(): void
    {
        $teacher = $this->makeTeacher();
        $course = $this->makeCourse($teacher, 1);
        $session1 = $this->completedSession($course, 2);
        $session2 = $this->completedSession($course, 3);

        $studentA = $this->makeStudent();
        $studentB = $this->makeStudent();
        $enrollmentA = Enrollment::create(['course_id' => $course->id, 'student_id' => $studentA->id, 'status' => 'active']);
        $enrollmentB = Enrollment::create(['course_id' => $course->id, 'student_id' => $studentB->id, 'status' => 'active']);

        $this->as($studentA)->postJson('/api/teacher-ratings', [
            'enrollment_id' => $enrollmentA->id,
            'course_session_id' => $session1->id,
            'stars' => 3,
        ])->assertCreated();

        $this->as($studentB)->postJson('/api/teacher-ratings', [
            'enrollment_id' => $enrollmentB->id,
            'course_session_id' => $session1->id,
            'stars' => 5,
        ])->assertCreated();

        $this->assertSame(8, $teacher->teacherProfile->fresh()->rating_total);
        $this->assertSame(2, TeacherRating::count());

        $this->as($studentA)->postJson('/api/teacher-ratings', [
            'enrollment_id' => $enrollmentA->id,
            'course_session_id' => $session1->id,
            'stars' => 5,
        ])->assertStatus(409);
        $this->assertSame(8, $teacher->teacherProfile->fresh()->rating_total);
    }

    public function test_rating_requires_completed_session_and_valid_authorization(): void
    {
        $teacher = $this->makeTeacher();
        $course = $this->makeCourse($teacher, 1);
        $student = $this->makeStudent();
        $enrollment = Enrollment::create(['course_id' => $course->id, 'student_id' => $student->id, 'status' => 'active']);
        $scheduled = CourseSession::create([
            'course_id' => $course->id,
            'session_no' => 2,
            'scheduled_at' => now()->addHour(),
            'status' => 'scheduled',
        ]);

        $this->as($student)->postJson('/api/teacher-ratings', [
            'enrollment_id' => $enrollment->id,
            'course_session_id' => $scheduled->id,
            'stars' => 5,
        ])->assertStatus(409);

        $this->as($this->makeStudent())->postJson('/api/teacher-ratings', [
            'enrollment_id' => $enrollment->id,
            'course_session_id' => $scheduled->id,
            'stars' => 5,
        ])->assertStatus(403);

        $this->as($student)->postJson('/api/teacher-ratings', [
            'enrollment_id' => $enrollment->id,
            'course_session_id' => $scheduled->id,
            'stars' => 6,
        ])->assertStatus(422);
    }

    public function test_schedule_exposes_rating_only_for_completed_session(): void
    {
        $teacher = $this->makeTeacher();
        $course = $this->makeCourse($teacher, 1);
        $student = $this->makeStudent();
        $enrollment = Enrollment::create(['course_id' => $course->id, 'student_id' => $student->id, 'status' => 'active']);
        $session = $this->completedSession($course, 2);

        $payload = $this->as($student)->getJson('/api/my-schedule')
            ->assertOk()
            ->json();

        $item = collect($payload['sessions'])->firstWhere('id', $session->id);
        $this->assertTrue($item['can_rate']);
        $this->assertNull($item['rated_stars']);
    }
}
