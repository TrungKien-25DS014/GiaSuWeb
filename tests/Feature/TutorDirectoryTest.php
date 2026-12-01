<?php

namespace Tests\Feature;

use App\Models\TeacherLocation;
use App\Models\TeacherProfile;
use Tests\TestCase;

/** Trang /tutors: tìm kiếm, lọc, phân trang phía máy chủ 30/trang, quyền riêng tư. */
class TutorDirectoryTest extends TestCase
{
    private function makeMany(int $n, array $profile = []): void
    {
        for ($i = 1; $i <= $n; $i++) {
            $this->makeTeacher($profile, ['full_name' => sprintf('Gia Sư %02d', $i)]);
        }
    }

    public function test_public_page_paginates_server_side_30_per_page(): void
    {
        $this->makeMany(65);

        $p1 = $this->get('/tutors')->assertOk()->assertSee('Tìm gia sư phù hợp với bạn')->assertSee('id="tutor-grid"', false);
        $this->assertSame(30, $p1->viewData('tutors')->count());
        $this->assertSame(65, $p1->viewData('tutors')->total());
        $this->assertSame(3, $p1->viewData('tutors')->lastPage());
        $this->assertSame(30, substr_count($this->elementHtml($p1->getContent(), 'tutor-grid'), 'data-tutor-card'));

        $p3 = $this->get('/tutors?page=3')->assertOk();
        $this->assertSame(5, $p3->viewData('tutors')->count());
        // Phân trang luôn in cả nút bị vô hiệu (span aria-disabled) nên phải kiểm tra liên kết thật (rel="next"/"prev").
        $p3->assertDontSee('rel="next"', false)->assertSee('rel="prev"', false);
        $p1->assertDontSee('rel="prev"', false)->assertSee('rel="next"', false);

        // Trang vượt quá -> về trang cuối thay vì hiện trang trống.
        $this->assertStringEndsWith('/tutors?page=3', $this->get('/tutors?page=99')->assertRedirect()->headers->get('Location'));
    }

    public function test_filters_persist_in_pagination_links_and_partial_returns_fragment(): void
    {
        $this->makeMany(40, ['experience_years' => 2]);

        // Tên tham số lọc/sắp xếp theo TutorDirectoryController: q, subject, rating, exp, sort (rating|experience|newest).
        // (Không dùng rating=... ở đây vì bộ lọc đó loại gia sư chưa có đánh giá thật — dữ liệu này chưa có ai được chấm.)
        $res = $this->get('/tutors?q=Gia&sort=experience&exp=1')->assertOk();
        $this->assertSame(40, $res->viewData('tutors')->total());
        $next = $res->viewData('tutors')->nextPageUrl();
        foreach (['q=Gia', 'sort=experience', 'exp=1'] as $param) {
            $this->assertStringContainsString($param, $next);
        }
        // ...và liên kết đó cũng có trong HTML đã render (dấu & được escape thành &amp;).
        $this->assertStringContainsString('href="'.e($next).'"', $res->getContent());
    }

    public function test_search_by_name_filter_by_subject_and_rating_and_empty_state(): void
    {
        $a = $this->makeTeacher(['subjects' => 'Toán, Vật lý', 'rating_avg_month' => 4.6], ['full_name' => 'Nguyễn Văn An']);
        $b = $this->makeTeacher(['subjects' => 'Tiếng Anh', 'rating_avg_month' => 3.2], ['full_name' => 'Trần Thị Bình']);
        $c = $this->makeTeacher(['subjects' => 'Toán'], ['full_name' => 'Lê Chưa Chấm']); // mặc định 5 sao nhưng chưa có đánh giá
        foreach ([$a, $b] as $t) {
            $subject = $t === $b ? 'Luyện IELTS' : 'Luyện đề Vật lý';
            $enroll = $this->enrollActive($this->makeStudent(), $this->makeCourse($t, 1, ['subject' => $subject]));
            \App\Models\TeacherRating::create(['teacher_id' => $t->teacherProfile->id, 'enrollment_id' => $enroll->id, 'stars' => 4, 'month_key' => now()->format('Y-m')]);
        }

        $names = fn ($url) => $this->get($url)->viewData('tutors')->map(fn ($t) => $t->user->full_name)->all();
        $this->assertSame(['Nguyễn Văn An'], $names('/tutors?q=Văn An'));
        $this->assertEqualsCanonicalizing(['Nguyễn Văn An', 'Lê Chưa Chấm'], $names('/tutors?subject=Toán'));
        $this->assertSame(['Trần Thị Bình'], $names('/tutors?subject=IELTS'));       // khớp theo môn của khóa học
        $this->assertSame(['Nguyễn Văn An'], $names('/tutors?rating=4'));             // loại gia sư chưa có đánh giá
        $this->assertCount(3, $names('/tutors?rating=banana&sort=zzz'));              // tham số rác bị bỏ qua
        $this->assertCount(3, $names('/tutors?rating=2.7'));                          // giá trị ngoài RATING_OPTIONS cũng bị bỏ qua

        $this->get('/tutors?q=KhongTonTai')->assertOk()->assertSee('Không tìm thấy gia sư phù hợp')->assertSee('Xóa bộ lọc');
        $this->get('/tutors')->assertSee('Chưa có đánh giá'); // card gia sư chưa được chấm
    }

    public function test_only_approved_active_teachers_and_no_private_data(): void
    {
        $ok = $this->makeTeacher([], ['full_name' => 'Cô Hiển Thị', 'email' => 'ok-secret@example.com', 'phone' => '0911222333']);
        $this->makeTeacher(['review_status' => 'pending'], ['full_name' => 'Chưa Duyệt']);
        $this->makeTeacher(['review_status' => 'rejected'], ['full_name' => 'Bị Từ Chối']);
        $this->makeTeacher([], ['full_name' => 'Bị Khóa', 'status' => 'suspended']);

        $this->get('/tutors')->assertOk()->assertSee('Cô Hiển Thị')
            ->assertDontSee('Chưa Duyệt')->assertDontSee('Bị Từ Chối')->assertDontSee('Bị Khóa')
            ->assertDontSee('ok-secret@example.com')->assertDontSee('0911222333');
    }

    public function test_location_only_exposed_when_valid_and_allowed(): void
    {
        // /tutors dùng card dạng lưới KHÔNG có tọa độ; card có data-lat chỉ còn ở trang chủ gia sư (/teacher, danh sách xem nhanh).
        $viewer = $this->makeTeacher([], ['full_name' => 'Gia Sư Đang Xem']);
        $t = $this->makeTeacher([], ['full_name' => 'Cô Có Vị Trí']);
        $none = $this->makeTeacher([], ['full_name' => 'Cô Vị Trí Giả']);
        TeacherLocation::create(['teacher_id' => $t->teacherProfile->id, 'lat' => 16.05, 'lng' => 108.2, 'is_online' => true, 'updated_at' => now()]);
        TeacherLocation::create(['teacher_id' => $none->teacherProfile->id, 'lat' => 0, 'lng' => 0, 'is_online' => true, 'updated_at' => now()]);

        $this->assertStringNotContainsString('data-lat=', $this->get('/tutors')->assertOk()->getContent());

        $html = $this->actingAs($viewer)->get('/teacher')->assertOk()->getContent();
        $this->assertStringContainsString('Cô Có Vị Trí', $html);
        $this->assertStringContainsString('data-lat="16.05"', $html);
        $this->assertSame(1, substr_count($html, 'data-lat='), 'Tọa độ (0,0) không hợp lệ không được lộ ra');

        // Tắt hiển thị gia sư ngoại tuyến + vị trí đã cũ => không lộ tọa độ.
        config(['giasu.map_show_offline' => false]);
        TeacherLocation::where('teacher_id', $t->teacherProfile->id)->update(['updated_at' => now()->subHour()]);
        $this->assertStringNotContainsString('data-lat=', $this->actingAs($viewer)->get('/teacher')->getContent());
    }

    public function test_viewer_context_by_role_and_teacher_nav_link(): void
    {
        $teacher = $this->makeTeacher();

        // Trang chủ gia sư: viewer cho biết gia sư nào là chính mình; chính mình không xuất hiện trong danh sách giới thiệu.
        $home = $this->actingAs($teacher)->get('/teacher')->assertOk()
            ->assertSee('href="'.route('tutors.index').'" class="main-nav__link">Danh sách gia sư</a>', false);
        $this->assertSame($teacher->teacherProfile->id, $home->viewData('viewer')['ownTeacherId']);

        // /tutors mở cùng danh sách hồ sơ cho cả ba vai trò, với CTA theo ngữ cảnh người xem.
        $this->actingAs($teacher)->get('/tutors')->assertOk()->assertSee('Tìm gia sư')
            ->assertSee('"canEnroll":false', false)->assertSee('"isGuest":false', false)
            ->assertSee('href="'.route('tutors.index').'" class="main-nav__link main-nav__link--active">Danh sách gia sư</a>', false);
        $this->actingAs($this->makeStudent())->get('/tutors')->assertOk()
            ->assertSee('"canEnroll":true', false)->assertSee('"isGuest":false', false);
        $this->asGuest()->get('/tutors')->assertOk()
            ->assertSee('"isGuest":true', false)->assertSee('"canEnroll":false', false)->assertSee('/login', false);
    }

    public function test_experience_filter_and_sort_options(): void
    {
        $this->makeTeacher(['experience_years' => 6], ['full_name' => 'Thầy Lâu Năm']);
        $this->makeTeacher(['experience_years' => 1], ['full_name' => 'Cô Mới Vào']);
        $names = fn ($url) => $this->get($url)->viewData('tutors')->map(fn ($t) => $t->user->full_name)->all();

        $this->assertSame(['Thầy Lâu Năm'], $names('/tutors?exp=5'));
        $this->assertEqualsCanonicalizing(['Thầy Lâu Năm', 'Cô Mới Vào'], $names('/tutors?exp=1'));
        $this->assertSame(['Thầy Lâu Năm', 'Cô Mới Vào'], $names('/tutors?sort=experience'));
        $this->assertCount(2, $names('/tutors?exp=999'));   // giá trị ngoài EXPERIENCE_OPTIONS bị bỏ qua
    }

    public function test_public_apis_used_by_panel_expose_no_contact_info(): void
    {
        $t = $this->makeTeacher(['bio' => 'Giới thiệu'], ['email' => 'panel-secret@example.com', 'phone' => '0900999888']);
        $this->makeCourse($t, 2);

        $json = $this->getJson('/api/teachers/'.$t->teacherProfile->id)->assertOk()->getContent();
        $this->assertStringNotContainsString('panel-secret@example.com', $json);
        $this->assertStringNotContainsString('0900999888', $json);
        $this->getJson('/api/courses?teacher_id='.$t->teacherProfile->id)->assertOk()->assertJsonPath('data.0.seats_left', null);
    }
}   