<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\TeacherLocation;
use App\Models\TeacherRating;
use Tests\TestCase;

/** Trang chủ gia sư (SSR) + API lịch dạy theo tháng. */
class TeacherHomeTest extends TestCase
{
    public function test_home_has_new_layout_and_no_removed_sections(): void
    {
        $teacher = $this->makeTeacher([], ['full_name' => 'Thầy Nam']);

        $this->actingAs($teacher)->get('/teacher')->assertOk()
            ->assertSee('Thầy Nam')
            ->assertSee('Danh sách các lớp dạy của bạn')
            ->assertSee('Gia sư nổi bật của tuần này')
            ->assertSee('Danh sách gia sư')
            ->assertSee('Lịch dạy sắp tới')
            ->assertSee('Thông báo gần đây')
            ->assertSee('page-wide', false)
            ->assertSee('js/teacher-home.js', false)
            ->assertDontSee('Bản đồ gia sư')
            ->assertDontSee('leaflet-map', false)
            ->assertDontSee('Buổi livestream sắp tới')
            ->assertDontSee('Khóa học của bạn')
            ->assertDontSee('Cộng đồng</h2>', false)
            ->assertDontSee('student-home.css', false);
    }

    public function test_summary_tiles_use_shared_glass_cards_and_keep_their_destinations(): void
    {
        $html = $this->actingAs($this->makeTeacher())->get('/teacher')->assertOk()->getContent();

        $this->assertStringContainsString('class="hero-stats hero-stats--glass th-pulse"', $html);
        $this->assertSame(3, substr_count($html, 'class="hero-stats__item" href='));
        $this->assertStringContainsString('class="hero-stats__item" href="#th-calendar-anchor"', $html);
        $this->assertStringContainsString('class="hero-stats__item" href="#th-students"', $html);
        $this->assertStringContainsString('>Buổi kế tiếp</span>', $html);
    }

    public function test_stats_use_real_data_of_logged_in_teacher_only(): void
    {
        $me = $this->makeTeacher();
        $other = $this->makeTeacher();
        $myCourse = $this->makeCourse($me, 3);
        $otherCourse = $this->makeCourse($other, 3);

        $s1 = $this->makeStudent();
        $this->enrollActive($s1, $myCourse);
        $this->enrollActive($s1, $this->makeCourse($me, 2)); // cùng 1 học viên, 2 khóa => đếm 1
        $this->enrollActive($this->makeStudent(), $otherCourse);
        TeacherRating::create(['teacher_id' => $me->teacherProfile->id, 'enrollment_id' => $this->enrollActive($this->makeStudent(), $myCourse)->id, 'stars' => 4, 'month_key' => now()->format('Y-m')]);

        $res = $this->actingAs($me)->get('/teacher')->assertOk();
        $stats = $res->viewData('stats');
        $this->assertSame(2, $stats['active_students']);
        $this->assertSame(2, $stats['open_courses']);
        $this->assertSame(4.0, $stats['month_rating']);
        $this->assertSame(1, $stats['month_rating_count']);
        $this->assertSame(5, $stats['upcoming_sessions']);
        $this->assertCount(2, $res->viewData('myCourses'));
    }

    public function test_upcoming_sessions_are_sorted_and_scoped_to_owner(): void
    {
        $me = $this->makeTeacher();
        $other = $this->makeTeacher();
        $late = $this->makeCourse($me, 1, ['subject' => 'Môn Muộn'], 20);
        $soon = $this->makeCourse($me, 1, ['subject' => 'Môn Sớm'], 2);
        $this->makeCourse($other, 1, ['subject' => 'Môn Của Người Khác'], 1);

        $res = $this->actingAs($me)->get('/teacher')->assertOk();
        $subjects = $res->viewData('upcomingSessions')->pluck('course.subject')->all();
        $this->assertSame(['Môn Sớm', 'Môn Muộn'], $subjects);
    }

    public function test_empty_states_and_pending_profile_notice(): void
    {
        $pending = $this->makeTeacher(['review_status' => 'pending']);
        $this->actingAs($pending)->get('/teacher')->assertOk()
            ->assertSee('chưa được duyệt nên chưa thể mở lớp')
            ->assertSee('Bạn chưa có buổi dạy nào sắp tới')
            ->assertSee('Bạn chưa có thông báo nào')
            ->assertSee('Chưa có dữ liệu');
    }

    public function test_notifications_show_only_own_with_read_state(): void
    {
        $me = $this->makeTeacher();
        $other = $this->makeTeacher();
        Notification::create(['user_id' => $me->id, 'type' => 'teacher.enrollment_pending', 'title' => 'Học viên mới đăng ký', 'body' => 'Nội dung A']);
        Notification::create(['user_id' => $me->id, 'type' => 'teacher.profile_approved', 'title' => 'Đã đọc rồi', 'read_at' => now()]);
        Notification::create(['user_id' => $other->id, 'type' => 'teacher.profile_approved', 'title' => 'Bí mật của người khác']);

        $res = $this->actingAs($me)->get('/teacher')->assertOk()
            ->assertSee('Học viên mới đăng ký')->assertSee('Chưa đọc')->assertSee('Đã đọc')
            ->assertDontSee('Bí mật của người khác');
        $this->assertSame(1, $res->viewData('unreadNotificationsCount'));
    }

    public function test_featured_requires_month_rating_excludes_self_and_list_has_no_duplicates(): void
    {
        $me = $this->makeTeacher();
        $rated = $this->makeTeacher(['rating_avg_month' => 4.7], ['full_name' => 'Cô Được Chấm']);
        $unrated = $this->makeTeacher([], ['full_name' => 'Cô Chưa Chấm']); // rating mặc định 5 nhưng chưa có đánh giá thật
        $enroll = $this->enrollActive($this->makeStudent(), $this->makeCourse($rated, 2));
        TeacherRating::create(['teacher_id' => $rated->teacherProfile->id, 'enrollment_id' => $enroll->id, 'stars' => 5, 'month_key' => now()->format('Y-m')]);
        // Chính gia sư đang đăng nhập có đánh giá cũng không được xuất hiện ở khối nổi bật.
        $own = $this->enrollActive($this->makeStudent(), $this->makeCourse($me, 2));
        TeacherRating::create(['teacher_id' => $me->teacherProfile->id, 'enrollment_id' => $own->id, 'stars' => 5, 'month_key' => now()->format('Y-m')]);

        $res = $this->actingAs($me)->get('/teacher')->assertOk();
        $this->assertSame([$rated->teacherProfile->id], $res->viewData('featuredTutors')->pluck('id')->all());
        $listIds = $res->viewData('tutorList')->pluck('id')->all();
        $this->assertSame([$unrated->teacherProfile->id], $listIds);
        $res->assertDontSee('lan-secret');
    }

    public function test_calendar_api_is_month_scoped_and_owner_only(): void
    {
        $me = $this->makeTeacher();
        $other = $this->makeTeacher();
        $course = \App\Models\Course::create(['teacher_id' => $me->teacherProfile->id, 'subject' => 'Môn Lịch', 'num_live_sessions' => 3, 'status' => 'published']);
        $course->sessions()->create(['session_no' => 1, 'scheduled_at' => '2026-11-05 19:00:00', 'status' => 'scheduled']);
        $course->sessions()->create(['session_no' => 2, 'scheduled_at' => '2026-12-01 08:00:00', 'status' => 'scheduled']);
        $course->sessions()->create(['session_no' => 3, 'scheduled_at' => '2026-11-07 09:30:00', 'status' => 'completed']);
        \App\Models\Course::create(['teacher_id' => $other->teacherProfile->id, 'subject' => 'X', 'num_live_sessions' => 1, 'status' => 'published'])->sessions()->create(['session_no' => 1, 'scheduled_at' => '2026-11-06 10:00:00', 'status' => 'scheduled']);

        $res = $this->as($me)->getJson('/api/teacher/sessions/calendar?month=2026-11')->assertOk();
        $this->assertSame(['2026-11-05', '2026-11-07'], collect($res->json('sessions'))->pluck('day')->all());
        $this->assertSame('19:00', $res->json('sessions.0.time'));

        $this->as($me)->getJson('/api/teacher/sessions/calendar?month=2026-13')->assertStatus(422);
        $this->as($me)->getJson('/api/teacher/sessions/calendar')->assertStatus(422);
        $this->as($this->makeStudent())->getJson('/api/teacher/sessions/calendar?month=2026-11')->assertForbidden();
        $this->asGuest()->getJson('/api/teacher/sessions/calendar?month=2026-11')->assertUnauthorized();
    }

    public function test_other_roles_cannot_open_teacher_home(): void
    {
        $this->actingAs($this->makeStudent())->get('/teacher')->assertRedirect(route('student.dashboard'));
    }
}
