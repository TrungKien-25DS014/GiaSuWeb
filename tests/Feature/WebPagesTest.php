<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\StudentAchievement;
use App\Models\TeacherLocation;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Kiểm thử lớp giao diện Laravel + Blade (session auth, middleware vai trò, dữ liệu truyền từ Controller).
 */
class WebPagesTest extends TestCase
{
    // ------------------------------------------------------------------ Trang công khai
    public function test_public_pages_render_for_guests(): void
    {
        // Trang chủ: lưới gia sư thay cho bản đồ lớn (HomeController::index -> randomTutors(10)); #teacher-map giữ làm neo cuộn.
        $this->makeTeacher(userAttrs: ['full_name' => 'Cô Công Khai']);
        $home = $this->get('/')->assertOk()
            ->assertSee('id="teacher-map"', false)->assertSee('id="tutors-grid-heading"', false)
            ->assertSee('id="home-tutor-grid"', false)->assertDontSee('id="leaflet-map"', false);
        $this->assertStringContainsString('Cô Công Khai', $this->elementHtml($home->getContent(), 'home-tutor-grid'));
        $this->get('/teacher-map')->assertNotFound(); // không có trang bản đồ riêng
        $this->get('/community')->assertOk()->assertSee('Cộng đồng học tập');
        $this->get('/achievements')->assertOk()->assertSee('Bảng thành tích');
        $this->get('/login')->assertOk()->assertSee('Đăng nhập');
        $this->get('/register')->assertOk()->assertSee('Tạo tài khoản');
        $this->get('/forgot-password')->assertOk();
    }

    public function test_home_passes_map_data_from_controller_and_hides_private_fields(): void
    {
        $teacher = $this->makeTeacher(['rating_avg_month' => 4.8], ['full_name' => 'Cô Lan', 'email' => 'lan-secret@example.com', 'phone' => '0900000001']);
        $this->makeCourse($teacher, 3, ['subject' => 'Toán nâng cao']);
        TeacherLocation::create(['teacher_id' => $teacher->teacherProfile->id, 'lat' => 16.05, 'lng' => 108.2, 'is_online' => true, 'updated_at' => now()]);

        $this->get('/')->assertOk()
            ->assertSee('Cô Lan')
            ->assertSee('Toán nâng cao')
            ->assertDontSee('lan-secret@example.com')
            ->assertDontSee('0900000001');
    }

    public function test_community_lists_only_approved_posts_and_flash_on_create(): void
    {
        $author = $this->makeStudent(['full_name' => 'Ngọc Diệp']);
        Post::create(['author_id' => $author->id, 'content' => 'Bài đã duyệt hiển thị', 'status' => 'approved']);
        Post::create(['author_id' => $author->id, 'content' => 'Bài chờ duyệt ẩn', 'status' => 'pending']);

        $this->get('/community')->assertOk()->assertSee('Bài đã duyệt hiển thị')->assertDontSee('Bài chờ duyệt ẩn');

        $this->post('/community/posts', ['content' => 'khách không đăng được'])->assertRedirect(route('login'));

        $this->actingAs($author)->post('/community/posts', ['content' => 'Bài mới gửi từ form Blade'])
            ->assertRedirect(route('community'))->assertSessionHas('success');
        $this->assertDatabaseHas('posts', ['content' => 'Bài mới gửi từ form Blade', 'status' => 'pending']);

        $this->actingAs($author)->post('/community/posts', ['content' => 'a'])->assertSessionHasErrors('content');
    }

    public function test_community_like_and_comment(): void
    {
        $u = $this->makeStudent();
        $post = Post::create(['author_id' => $u->id, 'content' => 'Nội dung bài', 'status' => 'approved']);

        $this->actingAs($u)->post(route('community.like', $post))->assertRedirect();
        $this->assertSame(1, $post->likes()->count());
        $this->actingAs($u)->post(route('community.like', $post))->assertRedirect();
        $this->assertSame(0, $post->likes()->count());

        $this->actingAs($u)->post(route('community.comment', $post), ['content' => 'Hay quá'])->assertRedirect();
        $this->assertDatabaseHas('comments', ['post_id' => $post->id, 'content' => 'Hay quá']);
    }

    // ------------------------------------------------------------------ Đăng nhập / đăng ký / session
    public function test_register_creates_session_and_redirects_by_role(): void
    {
        $this->post('/register', [
            'full_name' => 'Học Sinh Mới', 'email' => 'new@example.com', 'password' => 'Password@123',
            'password_confirmation' => 'Password@123', 'role' => 'student', 'terms' => '1',
        ])->assertRedirect(route('student.dashboard'));
        $this->assertAuthenticated();

        auth()->logout();
        $this->post('/register', [
            'full_name' => 'Gia Sư Mới', 'email' => 'gs@example.com', 'password' => 'Password@123',
            'password_confirmation' => 'Password@123', 'role' => 'teacher', 'terms' => '1',
        ] + $this->teacherRegistrationFields())->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseHas('teacher_profiles', ['review_status' => 'pending']);
    }

    public function test_register_validates_on_server(): void
    {
        $this->post('/register', ['full_name' => '', 'email' => 'x', 'password' => '1', 'role' => 'admin'])
            ->assertSessionHasErrors(['full_name', 'email', 'password', 'role', 'terms']);
        $this->assertGuest();
    }

    public function test_login_logout_and_status_checks(): void
    {
        $this->makeStudent(['email' => 's@example.com']);
        $this->makeStudent(['email' => 'sus@example.com', 'status' => 'suspended']);
        $this->makeStudent(['email' => 'ban@example.com', 'status' => 'banned']);

        $this->post('/login', ['email' => 's@example.com', 'password' => 'sai'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'sus@example.com', 'password' => 'Password@123'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'ban@example.com', 'password' => 'Password@123'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => 's@example.com', 'password' => 'Password@123'])->assertRedirect(route('student.dashboard'));
        $this->assertAuthenticated();

        $this->post('/logout')->assertRedirect(route('home'));
        $this->assertGuest();
    }

    public function test_web_login_never_uses_remember_and_logout_revokes_tokens(): void
    {
        $this->assertTrue((bool) config('session.expire_on_close'));

        $student = $this->makeStudent(['email' => 'close-session@example.com']);
        $student->createToken('old-api-token');

        $this->post('/login', [
            'email' => 'close-session@example.com',
            'password' => 'Password@123',
        ])->assertRedirect(route('student.dashboard'));

        $this->assertAuthenticated();
        $this->assertSame(0, $student->fresh()->tokens()->count());

        $response = $this->post('/logout')->assertRedirect(route('home'));
        $response->assertHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $this->assertGuest();
    }

    public function test_logged_in_user_is_redirected_away_from_login_page(): void
    {
        $t = $this->makeTeacher();
        $this->actingAs($t)->get('/login')->assertRedirect(route('teacher.dashboard'));
    }

    public function test_locked_account_with_live_session_is_logged_out(): void
    {
        $s = $this->makeStudent(['status' => 'suspended']);
        $this->actingAs($s)->get('/student')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    // ------------------------------------------------------------------ Phân quyền bằng middleware (không phải JS)
    public function test_role_areas_are_protected_by_laravel_middleware(): void
    {
        foreach (['/student', '/teacher', '/teacher/courses', '/admin', '/admin/users', '/admin/teachers', '/admin/approvals', '/admin/monitor', '/admin/config'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }

        $student = $this->makeStudent();
        $teacher = $this->makeTeacher();

        $this->actingAs($student)->get('/teacher')->assertRedirect(route('student.dashboard'));
        $this->actingAs($student)->get('/admin')->assertRedirect(route('student.dashboard'));
        $this->actingAs($teacher)->get('/student')->assertRedirect(route('teacher.dashboard'));
        $this->actingAs($teacher)->get('/admin/config')->assertRedirect(route('teacher.dashboard'));
        $this->actingAs($this->admin)->get('/teacher')->assertRedirect(route('admin.dashboard'));
        $this->actingAs($student)->get('/admin/users')->assertRedirect(route('student.dashboard'));
        $this->actingAs($teacher)->get('/admin/teachers')->assertRedirect(route('teacher.dashboard'));
    }

    public function test_home_tutor_grid_is_visible_to_every_role(): void
    {
        $this->makeTeacher(userAttrs: ['full_name' => 'Cô Lưới Gia Sư']);

        foreach ([null, $this->makeStudent(), $this->makeTeacher(), $this->admin] as $who) {
            $this->asGuest();
            $res = $who ? $this->actingAs($who)->get('/') : $this->get('/');
            $res->assertOk()->assertSee('id="home-tutor-grid"', false);
            $this->assertStringContainsString('Cô Lưới Gia Sư', $this->elementHtml($res->getContent(), 'home-tutor-grid'));
        }
    }

    public function test_each_role_dashboard_renders(): void
    {
        $student = $this->makeStudent(['full_name' => 'Minh Anh']);
        $teacher = $this->makeTeacher();

        $this->actingAs($student)->get('/student')->assertOk()->assertSee('Minh Anh')->assertSee('Khóa học của tôi');
        $this->actingAs($teacher)->get('/teacher')->assertOk()->assertSee('js/teacher-home.js', false);
        $this->actingAs($teacher)->get('/teacher/courses')->assertOk();
        foreach (['/admin', '/admin/users', '/admin/approvals', '/admin/monitor', '/admin/config'] as $u) {
            $this->actingAs($this->admin)->get($u)->assertOk()->assertSee('Cấu hình & Banner');
        }
    }

    public function test_navbar_changes_with_role_and_logout_is_a_csrf_form(): void
    {
        $this->get('/')->assertSee('Đăng nhập')->assertDontSee('Đăng xuất');
        $this->actingAs($this->makeStudent())->get('/')->assertSee('Đăng xuất')->assertSee('Khóa học của tôi');
        $this->actingAs($this->makeTeacher())->get('/teacher')->assertDontSee('Ví của tôi');
    }

    // ------------------------------------------------------------------ Khóa học (ủy quyền ở Laravel)
    public function test_student_course_detail_only_for_owner(): void
    {
        $teacher = $this->makeTeacher();
        $course = $this->makeCourse($teacher);
        $owner = $this->makeStudent();
        $other = $this->makeStudent();
        $enrollment = $this->registerAs($owner, $course);
        $this->asGuest();

        $this->actingAs($owner)->get(route('student.courses.show', $enrollment->id))->assertOk()->assertSee($enrollment->id);
        $this->actingAs($other)->get(route('student.courses.show', $enrollment->id))->assertForbidden();

        // Không còn trang thanh toán / checkout
        $this->actingAs($owner)->get("/courses/{$course->id}/checkout")->assertNotFound();
        $this->actingAs($owner)->get('/payment/result')->assertNotFound();
    }

    // ------------------------------------------------------------------ Thành tích
    public function test_achievements_public_board_and_student_submission_validated_by_laravel(): void
    {
        $student = $this->makeStudent(['full_name' => 'Đặng Minh Anh']);
        StudentAchievement::create(['student_id' => $student->id, 'level' => 'Chuỗi học 7 ngày', 'status' => 'approved', 'reviewed_at' => now()]);
        StudentAchievement::create(['student_id' => $student->id, 'level' => 'Đang chờ duyệt X', 'status' => 'pending']);

        $pendingOnly = $this->makeStudent(['full_name' => 'Chỉ Có Chờ Duyệt']);
        StudentAchievement::create(['student_id' => $pendingOnly->id, 'level' => 'Đang chờ duyệt X', 'status' => 'pending']);

        // Bảng xếp hạng chỉ tính thành tích ĐÃ DUYỆT
        $this->get('/achievements')->assertOk()->assertSee('Đặng Minh Anh')->assertDontSee('Chỉ Có Chờ Duyệt');

        // Form đề cử thành tích đã bị gỡ: không còn route web để gửi
        $this->post('/achievements', ['level' => 'X'])->assertStatus(405);
        $this->actingAs($student)->post('/achievements', ['level' => 'X'])->assertStatus(405);
        $this->get('/achievements')->assertOk()->assertDontSee('honor-form', false)->assertDontSee('Gửi yêu cầu vinh danh');
    }

    // ------------------------------------------------------------------ AJAX /api dùng chung session của website
    public function test_ajax_api_accepts_website_session_and_bearer_still_works(): void
    {
        $student = $this->makeStudent();
        $headers = ['Referer' => url('/student'), 'Accept' => 'application/json'];

        $this->withHeaders($headers)->actingAs($student, 'web')->getJson('/api/my-courses')->assertOk();
        $this->asGuest();
        $this->withHeaders($headers)->getJson('/api/my-courses')->assertStatus(401);
        $this->getJson('/api/teacher-locations')->assertOk();
    }
}
