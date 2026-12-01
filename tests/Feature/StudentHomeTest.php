<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\Notification;
use App\Models\StudentAttendance;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Trang chủ Học viên (/student) sau khi thiết kế lại: dữ liệu thật, đúng phạm vi, không lộ dữ liệu người khác. */
class StudentHomeTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_new_layout_sections_present_and_removed_sections_gone(): void
    {
        $student = $this->makeStudent(['full_name' => 'Minh Anh']);

        $res = $this->actingAs($student)->get('/student')->assertOk();

        $res->assertSee('Minh Anh')
            ->assertSee('Học một chút hôm nay.', false)
            ->assertSee('Tiếp nối hành trình học tập')
            ->assertSee('Một chút tập trung, thật nhiều tiến bộ.')
            ->assertSee('class="hero-stats hero-stats--glass"', false)
            ->assertSee('Chuỗi hiện tại')
            ->assertSee('Gia sư dành cho bạn')
            ->assertSee('Vườn học tập')
            ->assertDontSee('Gia sư nổi bật tuần này')
            ->assertSee('tutors-scholar.css', false)
            ->assertSee('Thông báo mới nhất')
            ->assertSee('css/student-home.css', false);
        // Trang chủ học viên hiện dùng lưới hồ sơ gia sư thay cho bản đồ lớn, nên không còn
        // yêu cầu leaflet-map / map-filters / window.teacherLocations ở đây.

        // Hai khu vực đã bị loại khỏi nội dung trang chủ
        $res->assertDontSee('Hoạt động gần đây')
            ->assertDontSee('id="activity-list"', false)
            ->assertDontSee('id="community-grid"', false)
            ->assertDontSee('Chia sẻ kinh nghiệm học tập cùng học viên khác');

        // Mục Cộng đồng trên navbar / footer vẫn còn, trang Cộng đồng vẫn hoạt động
        $res->assertSee('href="'.route('community').'"', false);
        $this->actingAs($student)->get('/community')->assertOk();
    }

    public function test_notifications_section_is_last_content_before_footer(): void
    {
        $html = $this->actingAs($this->makeStudent())->get('/student')->assertOk()->getContent();

        $this->assertLessThan(strpos($html, 'id="student-notifications"'), strpos($html, 'id="my-courses"'));
        $this->assertLessThan(strpos($html, '<footer'), strpos($html, 'id="student-notifications"'));
    }

    public function test_empty_states_without_fake_data(): void
    {
        $res = $this->actingAs($this->makeStudent())->get('/student')->assertOk();

        $res->assertSee('Bạn chưa có khóa học nào. Hãy khám phá khóa học phù hợp với mình.')
            ->assertSee('Khám phá khóa học')
            ->assertSee('Bạn chưa có thông báo nào.')
            ->assertSee('0</strong>', false)
            ->assertSee('ngày điểm danh')
            ->assertSee('Mầm non')
            ->assertSee('Điểm danh hôm nay để bắt đầu chuỗi của bạn.')
            ->assertSee('Điểm danh')
            ->assertDontSee('id="sh-continue-btn"><svg', false);
    }

    public function test_student_home_uses_one_tutor_directory_grid_with_featured_profiles_first(): void
    {
        $student = $this->makeStudent();
        $featured = $this->makeTeacher(['rating_avg_month' => 5], ['full_name' => 'Gia sư nổi bật']);
        $recommended = $this->makeTeacher(['rating_avg_month' => 4], ['full_name' => 'Gia sư gợi ý']);
        $this->makeCourse($featured, 1);
        $this->makeCourse($recommended, 1);
        for ($i = 1; $i <= 10; $i++) {
            $teacher = $this->makeTeacher(['rating_avg_month' => 3], ['full_name' => 'Gia sư khác '.$i]);
            $this->makeCourse($teacher, 1);
        }

        $res = $this->actingAs($student)->get('/student')->assertOk();
        $grid = $this->elementHtml($res->getContent(), 'home-tutor-grid');

        $this->assertCount(10, $res->viewData('tutors'));
        $this->assertSame(10, substr_count($grid, 'class="tc ts-card'));
        $this->assertSame(1, substr_count($res->getContent(), 'id="home-tutor-grid"'));
        $this->assertStringContainsString('data-initial="5"', $res->getContent());
        $this->assertStringContainsString('class="tc ts-card', $grid);
        $this->assertLessThan(strpos($grid, 'Gia sư gợi ý'), strpos($grid, 'Gia sư nổi bật'));
        $this->assertStringContainsString('class="ts-card__featured">Gia sư nổi bật</span>', $grid);
        $this->assertStringNotContainsString('featured-tutors-grid', $res->getContent());
    }

    public function test_active_course_shows_real_progress_and_continue_links(): void
    {
        Carbon::setTestNow('2026-10-14 12:00:00'); // Thứ Tư
        $student = $this->makeStudent();
        $teacher = $this->makeTeacher([], ['full_name' => 'Cô Lan Hương']);
        $course = $this->makeCourse($teacher, 5, ['subject' => 'Tiếng Anh']);
        $enrollment = $this->enrollActive($student, $course);
        $this->asGuest();

        // 2 buổi đã hoàn tất: 1 buổi trong tuần này (90 phút), 1 buổi tuần trước (60 phút, không tính vào "tuần này")
        $course->sessions()->where('session_no', 1)->update(['status' => 'completed', 'scheduled_at' => '2026-10-13 10:00:00', 'duration_minutes' => 90, 'title' => 'Làm quen']);
        $course->sessions()->where('session_no', 2)->update(['status' => 'completed', 'scheduled_at' => '2026-10-06 10:00:00', 'duration_minutes' => 60]);

        $res = $this->actingAs($student)->get('/student')->assertOk();

        $show = route('student.courses.show', $enrollment->id);
        $res->assertSee('Tiếng Anh')
            ->assertSee('Cô Lan Hương')
            ->assertSee('Đã học 2/5 buổi live')
            ->assertSee('40%')
            ->assertSee('aria-valuenow="40"', false)
            ->assertSee('1 giờ 30 phút')           // chỉ tính buổi trong tuần
            ->assertSee('Bài học tiếp theo')
            ->assertSee('href="'.$show.'"', false)
            ->assertSee('id="sh-continue-btn"', false);
        $this->assertSame(1, $res->viewData('activeCoursesCount'));
        $this->assertSame($enrollment->id, $res->viewData('continueTarget')->id);
    }

    public function test_student_can_check_in_once_per_day_without_a_scheduled_class(): void
    {
        Carbon::setTestNow('2026-10-14 12:00:00'); // Thứ Tư
        $student = $this->makeStudent();
        $dashboard = $this->actingAs($student)->get('/student')->assertOk();
        $this->assertTrue($dashboard->viewData('canCheckIn'));
        $dashboard->assertSee('Điểm danh')
            ->assertSee('sh-garden__plant--level-1', false)
            ->assertSee('images/garden/lv2.png');

        $this->assertDatabaseCount('student_attendances', 0);
        $this->actingAs($student)
            ->post(route('student.check-in'))
            ->assertRedirect(route('student.dashboard'))
            ->assertSessionHas('success', 'Điểm danh thành công! Chuỗi học tập đã được cập nhật.');

        $this->actingAs($student)
            ->post(route('student.check-in'))
            ->assertRedirect(route('student.dashboard'))
            ->assertSessionHas('error', 'Bạn đã điểm danh hôm nay rồi.');
        $this->assertDatabaseCount('student_attendances', 1);
        $this->assertDatabaseHas('student_attendances', [
            'student_id' => $student->id,
            'checked_in_on' => '2026-10-14',
        ]);

        $res = $this->actingAs($student)->get('/student')->assertOk();
        $progress = $res->viewData('learningProgress');

        $this->assertSame(1, $progress['streak_days']);
        $this->assertSame(0, $progress['stage_index']);
        $this->assertTrue($progress['checked_in_today']);
        $this->assertSame([false, false, true, false, false, false, false], array_column($progress['week_activity'], 'completed'));
        $res->assertSee('sh-garden__plant--level-1', false)
            ->assertSee('1</strong>', false)
            ->assertSee('ngày điểm danh')
            ->assertSee('images/garden/lv2.png')
            ->assertSee('Đã điểm danh')
            ->assertSee('Chuỗi hiện tại')
            ->assertDontSee('sh-garden__progress-card', false)
            ->assertDontSee('1000 ngày')
            ->assertDontSee('XP');
    }

    public function test_learning_garden_uses_three_levels_for_streak_ranges(): void
    {
        Carbon::setTestNow('2026-10-14 12:00:00');
        $student = $this->makeStudent();

        foreach (['2026-10-10', '2026-10-11', '2026-10-12', '2026-10-13', '2026-10-14'] as $date) {
            StudentAttendance::create(['student_id' => $student->id, 'checked_in_on' => $date]);
        }

        $res = $this->actingAs($student)->get('/student')->assertOk();
        $progress = $res->viewData('learningProgress');

        $this->assertSame(5, $progress['streak_days']);
        $this->assertSame(1, $progress['stage_index']);
        $this->assertSame('Cây non', $progress['current_stage']);
        $this->assertSame([true, true, true, false, false, false, false], array_column($progress['week_activity'], 'completed'));
    }

    public function test_learning_garden_keeps_level_boundaries_and_caps_at_level_three(): void
    {
        Carbon::setTestNow('2026-10-14 12:00:00');
        $cases = [
            [0, 0],
            [1, 0],
            [3, 0],
            [4, 1],
            [14, 1],
            [15, 2],
            [50, 2],
            [51, 2],
        ];

        foreach ($cases as [$streakDays, $expectedStage]) {
            $student = $this->makeStudent();
            for ($day = $streakDays - 1; $day >= 0; $day--) {
                StudentAttendance::create([
                    'student_id' => $student->id,
                    'checked_in_on' => now()->subDays($day)->toDateString(),
                ]);
            }

            $response = $this->actingAs($student)->get('/student')->assertOk();
            $this->assertSame($expectedStage, $response->viewData('learningProgress')['stage_index'], "Unexpected stage for a {$streakDays}-day streak.");
            $level = $expectedStage + 1;
            $image = [1 => 'lv2.png', 2 => 'lv1.png', 3 => 'lv3.png'][$level];
            $response->assertSee("sh-garden__plant--level-{$level}", false)
                ->assertSee("images/garden/{$image}");
        }
    }

    public function test_learning_streak_resets_after_a_day_without_check_in(): void
    {
        Carbon::setTestNow('2026-10-14 12:00:00');
        $student = $this->makeStudent();
        StudentAttendance::create(['student_id' => $student->id, 'checked_in_on' => '2026-10-12']);

        $res = $this->actingAs($student)->get('/student')->assertOk();

        $this->assertSame(0, $res->viewData('studyStreakDays'));
    }

    public function test_checking_in_after_missing_yesterday_starts_a_new_streak(): void
    {
        Carbon::setTestNow('2026-10-14 12:00:00');
        $student = $this->makeStudent();
        StudentAttendance::create(['student_id' => $student->id, 'checked_in_on' => '2026-10-12']);
        $course = $this->makeCourse($this->makeTeacher(), 1);
        $this->enrollActive($student, $course);
        $course->sessions()->where('session_no', 1)->update(['scheduled_at' => '2026-10-14 13:00:00']);

        $beforeCheckIn = $this->actingAs($student)->get('/student')->assertOk();
        $this->assertSame(0, $beforeCheckIn->viewData('studyStreakDays'));
        $beforeCheckIn->assertSee('Bạn đã bỏ lỡ hôm qua; chuỗi cũ đã kết thúc.');

        $this->actingAs($student)->post(route('student.check-in'))->assertRedirect(route('student.dashboard'));
        $afterCheckIn = $this->actingAs($student)->get('/student')->assertOk();
        $this->assertSame(1, $afterCheckIn->viewData('studyStreakDays'));
    }

    public function test_pending_enrollment_is_not_enterable_and_rejected_is_hidden(): void
    {
        $student = $this->makeStudent();
        $teacher = $this->makeTeacher();
        $pending = $this->registerAs($student, $this->makeCourse($teacher, 3, ['subject' => 'Toán']));
        $rejected = $this->registerAs($student, $this->makeCourse($teacher, 3, ['subject' => 'Vật lý']));
        $rejected->update(['status' => 'rejected']);
        $this->asGuest();

        $res = $this->actingAs($student)->get('/student')->assertOk();

        // Đăng ký chờ xác nhận / bị từ chối không phải "đang học": không vào tab Đang học, chỉ có dòng nhắc số khóa đang chờ.
        $res->assertSee('Bạn có 1 khóa đang chờ gia sư xác nhận.')
            ->assertSee('Đang học (<span data-sh-learning-count>0</span>)', false)
            ->assertDontSee('href="'.route('student.courses.show', $pending->id).'"', false)
            ->assertDontSee('href="'.route('student.courses.show', $rejected->id).'"', false);
        $this->assertCount(1, $res->viewData('journey'));
        $this->assertNull($res->viewData('continueTarget'));
    }

    public function test_journey_shows_at_most_three_and_prefers_active(): void
    {
        $student = $this->makeStudent();
        $teacher = $this->makeTeacher();
        $ids = [];
        foreach (['A', 'B', 'C'] as $s) {
            $ids[] = $this->registerAs($student, $this->makeCourse($teacher, 3, ['subject' => 'Pending '.$s]))->id;
        }
        $active = $this->enrollActive($student, $this->makeCourse($teacher, 3, ['subject' => 'Đang học thật']));
        $this->asGuest();

        $journey = $this->actingAs($student)->get('/student')->assertOk()->viewData('journey');

        $this->assertCount(3, $journey);
        $this->assertSame($active->id, $journey->first()->id);
    }

    public function test_notifications_only_own_and_not_marked_read_by_opening_home(): void
    {
        $student = $this->makeStudent();
        $other = $this->makeStudent();
        $mine = Notification::create(['user_id' => $student->id, 'type' => 'student.enrollment_confirmed', 'title' => 'Thông báo của tôi', 'body' => 'Nội dung A', 'link_url' => route('student.courses')]);
        Notification::create(['user_id' => $student->id, 'type' => 'student.achievement_approved', 'title' => 'Đã đọc rồi', 'read_at' => now()]);
        Notification::create(['user_id' => $other->id, 'type' => 'student.enrollment_rejected', 'title' => 'Bí mật của người khác']);

        $res = $this->actingAs($student)->get('/student')->assertOk();

        $res->assertSee('Thông báo của tôi')
            ->assertSee('Nội dung A')
            ->assertSee('Đã đọc rồi')
            ->assertSee('Chưa đọc')
            ->assertSee('Đã đọc')
            ->assertDontSee('Bí mật của người khác')
            ->assertSee('Xem tất cả thông báo');
        $this->assertSame(1, $res->viewData('unreadNotificationsCount'));
        $this->assertNull($mine->fresh()->read_at, 'Mở trang chủ không được tự đánh dấu đã đọc');
    }

    public function test_other_roles_and_guest_home_unaffected(): void
    {
        $this->makeTeacher(userAttrs: ['full_name' => 'Cô Hiển Thị Công Khai']);
        $home = $this->get('/')->assertOk()->assertSee('id="home-tutor-grid"', false)->assertDontSee('student-home.css', false);
        $this->assertStringContainsString('Cô Hiển Thị Công Khai', $this->elementHtml($home->getContent(), 'home-tutor-grid'));
        $this->actingAs($this->makeTeacher())->get('/teacher')->assertOk()->assertSee('js/teacher-home.js', false)->assertDontSee('student-home.css', false);
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertDontSee('student-home.css', false);
    }

    public function test_enrollment_model_untouched_by_view(): void
    {
        $student = $this->makeStudent();
        $e = $this->registerAs($student, $this->makeCourse($this->makeTeacher()));
        $this->asGuest();
        $this->actingAs($student)->get('/student')->assertOk();

        $this->assertSame('pending_confirmation', Enrollment::find($e->id)->status);
    }

    public function test_course_tabs_split_suggested_and_learning_by_current_student(): void
    {
        $student = $this->makeStudent();
        $other = $this->makeStudent();
        $teacher = $this->makeTeacher([], ['full_name' => 'Thầy Gợi Ý']);
        $learningCourse = $this->makeCourse($teacher, 3, ['subject' => 'Đang học của tôi']);
        $pendingCourse = $this->makeCourse($teacher, 3, ['subject' => 'Đang chờ của tôi']);
        $openCourse = $this->makeCourse($teacher, 3, ['subject' => 'Khóa còn mở']);
        $othersCourse = $this->makeCourse($teacher, 3, ['subject' => 'Khóa của bạn khác']);
        $mine = $this->enrollActive($student, $learningCourse);
        $this->registerAs($student, $pendingCourse);
        $this->enrollActive($other, $othersCourse);
        $this->asGuest();

        $res = $this->actingAs($student)->get('/student')->assertOk();

        // Đang học: chỉ khóa active của chính học sinh; số trên tab khớp danh sách
        $this->assertSame([$mine->id], $res->viewData('learning')->pluck('id')->all());
        $res->assertSee('Đang học (<span data-sh-learning-count>1</span>)', false)
            ->assertSee('data-sh-tab="suggested"', false)
            ->assertSee('href="'.route('student.courses.show', $mine->id).'"', false);

        // Gợi ý: không chứa khóa đã đăng ký (active/pending) của mình; khóa người khác đăng ký vẫn gợi ý được
        $suggestedIds = $res->viewData('suggestedCourses')->pluck('id')->all();
        $this->assertContains($openCourse->id, $suggestedIds);
        $this->assertContains($othersCourse->id, $suggestedIds);
        $this->assertNotContains($learningCourse->id, $suggestedIds);
        $this->assertNotContains($pendingCourse->id, $suggestedIds);
        $res->assertSee('data-enroll-course="'.$openCourse->id.'"', false)
            ->assertDontSee('data-enroll-course="'.$learningCourse->id.'"', false);
    }

    public function test_view_all_marks_extra_cards_without_duplicating_them(): void
    {
        $student = $this->makeStudent();
        $teacher = $this->makeTeacher();
        for ($i = 1; $i <= 6; $i++) {
            $this->makeCourse($teacher, 3, ['subject' => 'Gợi ý số '.$i]);
        }

        $html = $this->actingAs($student)->get('/student')->assertOk()->getContent();

        $this->assertSame(6, substr_count($html, 'data-enroll-course='));          // mỗi khóa đúng 1 card
        $this->assertSame(1, substr_count($html, ' is-extra'));                    // card thứ 6 ẩn bằng class
        $this->assertStringContainsString('data-sh-toggle-all', $html);
        $this->assertStringContainsString('data-reveal="fade-up"', $html);
        $this->assertStringContainsString('js/reveal.js', $html);
    }

    public function test_courses_page_uses_card_ui_and_keeps_filters_and_own_enrollment_only(): void
    {
        $student = $this->makeStudent();
        $other = $this->makeStudent();
        $teacher = $this->makeTeacher();
        $mineCourse = $this->makeCourse($teacher, 4, ['subject' => 'Toán']);
        $openCourse = $this->makeCourse($teacher, 4, ['subject' => 'Vật lý']);
        $othersCourse = $this->makeCourse($teacher, 4, ['subject' => 'Tiếng Anh']);
        $mine = $this->enrollActive($student, $mineCourse);
        $this->enrollActive($other, $othersCourse);
        $this->asGuest();

        $res = $this->actingAs($student)->get('/student/courses')->assertOk();
        $res->assertSee('css/student-home.css', false)
            ->assertSee('class="sh-cc ', false)
            ->assertSee('data-card-design="reference"', false)
            ->assertSee('course-reference-card__metrics', false)
            ->assertSee('student-course-card__progress', false)
            ->assertSee('student-course-card__status', false)
            ->assertSee('student-course-card__next', false)
            ->assertSee('chỗ còn lại')
            ->assertSee('data-reveal="fade-up"', false)
            ->assertSee('href="'.route('student.courses.show', $mine->id).'"', false)
            ->assertSee('data-enroll-course="'.$openCourse->id.'"', false)
            ->assertSee('data-enroll-course="'.$othersCourse->id.'"', false)   // khóa người khác đăng ký vẫn là "chưa đăng ký" với mình
            ->assertDontSee('data-enroll-course="'.$mineCourse->id.'"', false);

        $this->actingAs($student)->get('/student/courses?enrolled=yes')->assertOk()
            ->assertSee('Đã học 0/4 buổi live')
            ->assertDontSee('data-enroll-course', false);
        $this->actingAs($student)->get('/student/courses?subject=Vật lý')->assertOk()
            ->assertSee('data-enroll-course="'.$openCourse->id.'"', false)
            ->assertDontSee('data-enroll-course="'.$othersCourse->id.'"', false);
    }
}
