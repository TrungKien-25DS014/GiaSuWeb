<?php

namespace Tests\Feature;

use App\Models\TeacherRating;
use App\Models\TeacherSuspension;
use App\Services\RatingService;
use Tests\TestCase;

class RatingSuspensionTest extends TestCase
{
    protected function activeStudentOf($course)
    {
        $student = $this->makeStudent();
        $e = $this->enrollActive($student, $course);

        return [$student, $e];
    }

    public function test_student_rates_teacher_and_monthly_average_updates(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        [$s1, $e1] = $this->activeStudentOf($course);
        [$s2, $e2] = $this->activeStudentOf($course);

        $this->as($s1)->postJson('/api/teacher-ratings', ['enrollment_id' => $e1->id, 'stars' => 4, 'comment' => 'Dạy dễ hiểu'])->assertCreated();
        $this->as($s2)->postJson('/api/teacher-ratings', ['enrollment_id' => $e2->id, 'stars' => 2])->assertCreated();

        $this->assertSame(3.0, $t->teacherProfile->fresh()->rating_avg_month);

        // Chấm lại trong cùng tháng = cập nhật, không nhân đôi phiếu
        $this->as($s2)->postJson('/api/teacher-ratings', ['enrollment_id' => $e2->id, 'stars' => 4])->assertCreated();
        $this->assertSame(2, TeacherRating::count());
        $this->assertSame(4.0, $t->teacherProfile->fresh()->rating_avg_month);
    }

    public function test_rating_validation_and_authorization(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        [$s, $e] = $this->activeStudentOf($course);

        $this->as($s)->postJson('/api/teacher-ratings', ['enrollment_id' => $e->id, 'stars' => 6])->assertStatus(422);
        $this->as($s)->postJson('/api/teacher-ratings', ['enrollment_id' => $e->id, 'stars' => 0])->assertStatus(422);
        $this->as($this->makeStudent())->postJson('/api/teacher-ratings', ['enrollment_id' => $e->id, 'stars' => 5])->assertStatus(403);

        // Chưa được gia sư nhận thì chưa được đánh giá
        $pending = $this->registerAs($this->makeStudent(), $course);
        $this->as($pending->student)->postJson('/api/teacher-ratings', ['enrollment_id' => $pending->id, 'stars' => 1])->assertStatus(409);
    }

    public function test_public_teacher_page_and_reviews_hide_private_data(): void
    {
        $t = $this->makeTeacher(['bio' => 'Giáo viên giỏi'], ['email' => 'private-teacher@example.com']);
        $course = $this->makeCourse($t);
        [$s, $e] = $this->activeStudentOf($course);
        $this->as($s)->postJson('/api/teacher-ratings', ['enrollment_id' => $e->id, 'stars' => 5, 'comment' => 'Rất tốt'])->assertCreated();

        $id = $t->teacherProfile->id;
        $res = $this->asGuest()->getJson("/api/teachers/{$id}")->assertOk()
            ->assertJsonPath('bio', 'Giáo viên giỏi')->assertJsonPath('rating_count', 1)->assertJsonPath('students_taught', 1);
        foreach (['private-teacher@example.com', 'bank_account'] as $leak) {
            $this->assertStringNotContainsString($leak, $res->getContent());
        }
        $this->assertCount(1, $res->json('courses'));

        $this->getJson("/api/teachers/{$id}/reviews")->assertOk()->assertJsonPath('data.0.comment', 'Rất tốt');

        $pending = $this->makeTeacher(['review_status' => 'pending']);
        $this->getJson("/api/teachers/{$pending->teacherProfile->id}")->assertStatus(404);
    }

    public function test_suspension_days_formula(): void
    {
        $this->assertSame(90, RatingService::suspensionDays(1.0));
        $this->assertSame(60, RatingService::suspensionDays(1.5));
        $this->assertSame(30, RatingService::suspensionDays(2.0));
        $this->assertSame(75, RatingService::suspensionDays(1.25));

        $this->setConfig('suspension_max_days', 120);
        $this->setConfig('suspension_min_days', 60);
        $this->assertSame(120, RatingService::suspensionDays(1.0));
        $this->assertSame(60, RatingService::suspensionDays(2.0));
    }

    public function test_monthly_job_suspends_only_teachers_with_average_between_1_and_2(): void
    {
        $bad = $this->makeTeacher();
        $ok = $this->makeTeacher();
        $edge = $this->makeTeacher();
        $month = now()->subMonthNoOverflow()->format('Y-m');

        $rate = function ($teacher, array $stars) use ($month) {
            foreach ($stars as $i => $star) {
                $course = $this->makeCourse($teacher, 1);
                $e = $this->enrollActive($this->makeStudent(), $course);
                TeacherRating::create(['teacher_id' => $teacher->teacherProfile->id, 'enrollment_id' => $e->id, 'stars' => $star, 'month_key' => $month]);
            }
        };
        $rate($bad, [1, 2]);          // TB 1.5 => khóa 60 ngày
        $rate($ok, [5, 4]);           // TB 4.5 => không khóa
        $rate($edge, [3, 2]);         // TB 2.5 => không khóa (> 2)

        $badToken = $bad->createToken('t')->plainTextToken;

        $this->artisan('schedule:calc-monthly-suspensions')->assertSuccessful();

        $this->assertSame('suspended', $bad->fresh()->status);
        $this->assertSame('active', $ok->fresh()->status);
        $this->assertSame('active', $edge->fresh()->status);

        $s = TeacherSuspension::first();
        $this->assertSame(1.5, $s->avg_rating);
        $this->assertSame(60, (int) round($s->suspended_from->diffInDays($s->suspended_until)));

        // Token cũ bị thu hồi + không đăng nhập lại được
        $this->assertSame(0, $bad->tokens()->count());
        $this->postJson('/api/auth/login', ['email' => $bad->email, 'password' => 'Password@123'])->assertStatus(403);

        // Chạy lại: không khóa lần 2
        $this->artisan('schedule:calc-monthly-suspensions')->assertSuccessful();
        $this->assertSame(1, TeacherSuspension::count());
    }

    public function test_suspension_is_lifted_after_expiry_but_never_touches_banned(): void
    {
        $t = $this->makeTeacher(userAttrs: ['status' => 'suspended']);
        $banned = $this->makeTeacher(userAttrs: ['status' => 'banned']);
        $mk = fn ($teacher, $until) => TeacherSuspension::create([
            'teacher_id' => $teacher->teacherProfile->id, 'month_key' => '2026-01', 'avg_rating' => 1.2,
            'suspended_from' => now()->subDays(40), 'suspended_until' => $until,
        ]);
        $s = $mk($t, now()->subDay());
        $mk($banned, now()->subDay());

        $this->artisan('schedule:lift-suspensions')->assertSuccessful();

        $this->assertSame('active', $t->fresh()->status);
        $this->assertNotNull($s->fresh()->lifted_at);
        $this->assertSame('banned', $banned->fresh()->status);

        // Còn hạn thì giữ nguyên
        $t2 = $this->makeTeacher(userAttrs: ['status' => 'suspended']);
        $mk($t2, now()->addDays(5));
        $this->artisan('schedule:lift-suspensions');
        $this->assertSame('suspended', $t2->fresh()->status);
    }
}
