<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\StudentAchievement;
use App\Models\TeacherRating;
use App\Services\PublicContentService;
use Illuminate\Pagination\Paginator;
use Tests\TestCase;

class AchievementRankingTest extends TestCase
{
    public function test_admin_teacher_ranking_uses_cumulative_stars_and_competition_ranks_across_pages(): void
    {
        $first = $this->makeTeacher(['rating_total' => 8]);
        $this->makeTeacher(['rating_total' => 8]);
        $this->makeTeacher(['rating_total' => 2]);
        $this->makeTeacher(['review_status' => 'pending', 'rating_total' => 99]);
        $this->makeTeacher(['rating_total' => 100], ['status' => 'suspended']);

        $course = $this->makeCourse($first);
        $enrollment = Enrollment::create([
            'course_id' => $course->id,
            'student_id' => $this->makeStudent()->id,
            'status' => 'completed',
        ]);
        TeacherRating::create([
            'teacher_id' => $first->teacherProfile->id,
            'enrollment_id' => $enrollment->id,
            'stars' => 5,
            'month_key' => now()->format('Y-m'),
        ]);

        $service = app(PublicContentService::class);
        $pageOne = $service->adminTeacherRanking(2);
        Paginator::currentPageResolver(fn (string $pageName) => 2);
        $pageTwo = $service->adminTeacherRanking(2);
        Paginator::currentPageResolver(fn (string $pageName) => (int) request()->input($pageName, 1));

        $this->assertSame(3, $pageOne->total());
        $this->assertSame([1, 1], $pageOne->getCollection()->pluck('rank')->map(fn ($rank) => (int) $rank)->all());
        $this->assertSame(3, (int) $pageTwo->getCollection()->first()->rank);
        $stats = $service->adminAchievementStats();
        $this->assertSame(3, $stats['teacher_count']);
        $this->assertSame(8.0, $stats['average_cumulative_stars']);
        $this->assertSame(8, $stats['max_cumulative_stars']);
    }

    public function test_admin_student_ranking_counts_only_approved_achievements_and_keeps_tied_ranks(): void
    {
        $first = $this->makeStudent();
        $tied = $this->makeStudent();
        $third = $this->makeStudent();

        foreach ([$first, $tied] as $student) {
            foreach (range(1, 2) as $index) {
                StudentAchievement::create([
                    'student_id' => $student->id,
                    'level' => 'Thành tích '.$index,
                    'status' => 'approved',
                    'reviewed_at' => now()->subDays($index),
                ]);
            }
        }

        StudentAchievement::create([
            'student_id' => $third->id,
            'level' => 'Thành tích',
            'status' => 'approved',
            'reviewed_at' => now(),
        ]);
        StudentAchievement::create([
            'student_id' => $third->id,
            'level' => 'Đang chờ',
            'status' => 'pending',
        ]);

        $service = app(PublicContentService::class);
        $pageOne = $service->adminStudentAchievementRanking(2);
        Paginator::currentPageResolver(fn (string $pageName) => 2);
        $pageTwo = $service->adminStudentAchievementRanking(2);
        Paginator::currentPageResolver(fn (string $pageName) => (int) request()->input($pageName, 1));
        $stats = $service->adminAchievementStats();

        $this->assertSame(3, $pageOne->total());
        $this->assertSame([1, 1], $pageOne->getCollection()->pluck('rank')->map(fn ($rank) => (int) $rank)->all());
        $this->assertSame(3, (int) $pageTwo->getCollection()->first()->rank);
        $this->assertSame(3, $stats['student_count']);
        $this->assertSame(5, $stats['approved_achievement_count']);
        $this->assertSame(2, $stats['max_student_achievements']);
    }
}
