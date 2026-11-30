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
 * Kiểm thử đợt cải thiện UI/UX: Bảng tin hôm nay, gia sư nổi bật, trạng thái online/offline trên bản đồ,
 * trang Cộng đồng (tìm kiếm/lọc/sắp xếp), trang Thành tích (Top 3 + 15 hàng + form vinh danh có ảnh).
 */
class UiRedesignTest extends TestCase
{
    // ------------------------------------------------------------------ Trang chủ: Bảng tin hôm nay
    public function test_home_feed_shows_only_public_activities_newest_first(): void
    {
        $this->travelTo(now()->subDays(3));
        $oldTeacher = $this->makeTeacher(userAttrs: ['full_name' => 'Thầy Cũ Nhất']);
        $this->travelBack();

        $teacher = $this->makeTeacher(['subjects' => 'Toán, Lý'], ['full_name' => 'Cô Mới Đăng Ký', 'email' => 'feed-secret@example.com']);
        $this->makeTeacher(['review_status' => 'pending'], ['full_name' => 'Gia Sư Chưa Duyệt']);
        $this->makeCourse($teacher, 4, ['subject' => 'Khóa Sinh Học Mới']);
        $this->makeCourse($teacher, 4, ['subject' => 'Khóa Nháp Ẩn', 'status' => 'draft']);

        $res = $this->get('/')->assertOk()
            ->assertSee('Bảng tin hôm nay')
            ->assertSee('Cập nhật những hoạt động mới nhất trên GiaSuWeb')
            ->assertDontSee('Gia Sư Chưa Duyệt')
            ->assertDontSee('Khóa Nháp Ẩn')
            ->assertDontSee('feed-secret@example.com')
            ->assertDontSee('Khám phá dễ dàng')           // section cũ đã được thay
            ->assertDontSee('Tìm gia sư gần bạn');

        // Lưới "gia sư ngẫu nhiên" (randomTutors(10)) nằm trước bảng tin và liệt kê tên gia sư theo thứ tự ngẫu nhiên,
        // nên thứ tự và nội dung chỉ được kiểm tra bên trong khối #home-feed, không tìm trên toàn trang.
        $feed = $this->elementHtml($res->getContent(), 'home-feed');
        foreach (['Cô Mới Đăng Ký', 'Khóa Sinh Học Mới', 'Thầy Cũ Nhất'] as $expected) {
            $this->assertStringContainsString($expected, $feed);
        }
        foreach (['Gia Sư Chưa Duyệt', 'Khóa Nháp Ẩn', 'feed-secret@example.com'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $feed);
        }
        $this->assertLessThan(strpos($feed, 'Thầy Cũ Nhất'), strpos($feed, 'Cô Mới Đăng Ký'), 'Mới nhất phải đứng trước');
        $this->assertNotNull($oldTeacher);
    }

    public function test_home_feed_is_capped_at_15_rows_and_has_empty_state(): void
    {
        $this->get('/')->assertOk()->assertSee('Chưa có hoạt động nào');

        foreach (range(1, 20) as $i) {
            $this->makeTeacher(userAttrs: ['full_name' => "Gia Sư Số {$i}"]);
        }
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertSame(15, substr_count($html, 'class="feed-row"'));
    }

    public function test_service_activities_are_sorted_and_limited(): void
    {
        $t = $this->makeTeacher();
        foreach (range(1, 12) as $i) {
            $this->makeCourse($t, 1, ['subject' => "Môn {$i}"]);
        }
        $acts = app(\App\Services\PublicContentService::class)->latestActivities(15);
        $this->assertCount(13, $acts); // 1 gia sư + 12 khóa — không tạo dữ liệu bù
        $times = $acts->pluck('at')->map->timestamp->all();
        $sorted = $times;
        rsort($sorted);
        $this->assertSame($sorted, $times);
    }

    // ------------------------------------------------------------------ Trang chủ: gộp gia sư nổi bật và danh sách gia sư
    public function test_home_tutor_grid_prioritizes_unique_featured_tutors_then_fills_with_random_profiles(): void
    {
        $star = $this->makeTeacher(['rating_avg_month' => 4.9], ['full_name' => 'Sao Năm Sao']);
        foreach (['A', 'B', 'C', 'D'] as $s) {
            $this->makeCourse($star, 2, ['subject' => "Khóa {$s}"]);
        }
        $second = $this->makeTeacher(['rating_avg_month' => 4.5], ['full_name' => 'Hạng Hai']);
        $this->makeCourse($second, 2, ['subject' => 'Khóa Hạng Hai']);
        $third = $this->makeTeacher(['rating_avg_month' => 4.0], ['full_name' => 'Hạng Ba']);
        $this->makeCourse($third, 2, ['subject' => 'Khóa Hạng Ba']);
        $fourth = $this->makeTeacher(['rating_avg_month' => 3.0], ['full_name' => 'Hạng Bốn']);
        $this->makeCourse($fourth, 2, ['subject' => 'Khóa Hạng Bốn']);
        $randomOne = $this->makeTeacher(userAttrs: ['full_name' => 'Gia Sư Bổ Sung Một']);
        $randomTwo = $this->makeTeacher(userAttrs: ['full_name' => 'Gia Sư Bổ Sung Hai']);
        $randomTutorIds = [$randomOne->teacherProfile->id, $randomTwo->teacherProfile->id];
        for ($i = 3; $i <= 8; $i++) {
            $random = $this->makeTeacher(userAttrs: ['full_name' => "Gia Sư Bổ Sung {$i}"]);
            $randomTutorIds[] = $random->teacherProfile->id;
        }

        $service = app(\App\Services\PublicContentService::class);
        $featured = $service->featuredTutors(4);
        $featuredIds = [$star->teacherProfile->id, $second->teacherProfile->id, $third->teacherProfile->id, $fourth->teacherProfile->id];
        $this->assertSame($featuredIds, $featured->pluck('teacher_id')->all());

        $homeTutors = $service->homepageTutors(10);
        $this->assertSame($featuredIds, $homeTutors->take(4)->pluck('id')->all());
        $this->assertCount(10, $homeTutors);
        $this->assertCount(6, $homeTutors->slice(4));
        $this->assertEmpty(array_diff($homeTutors->slice(4)->pluck('id')->all(), $randomTutorIds));
        $this->assertSame(4, $homeTutors->filter(fn ($tutor) => $tutor->is_featured)->count());

        $this->withoutExceptionHandling();
        $html = $this->get('/')->assertOk()->getContent();
        $grid = $this->elementHtml($html, 'home-tutor-grid');
        $courseGrid = $this->elementHtml($html, 'home-course-grid');
        $this->assertSame(10, substr_count($grid, 'class="tc ts-card"'));
        $this->assertSame(4, substr_count($grid, 'class="ts-card__featured"'));
        $this->assertSame(5, substr_count($courseGrid, 'class="card course-card home-course-card"'));
        $this->assertStringContainsString('Khóa A', $courseGrid);
        $this->assertStringContainsString('data-card-design="reference"', $courseGrid);
        $this->assertStringContainsString('course-reference-card__metrics', $courseGrid);
        $this->assertStringNotContainsString('class="tutor-tile"', $html);
        $this->assertStringNotContainsString('id="featured-tutors"', $html);
        foreach (['Sao Năm Sao', 'Hạng Hai', 'Hạng Ba', 'Hạng Bốn'] as $name) {
            $this->assertStringContainsString($name, $grid);
        }
    }

    // ------------------------------------------------------------------ Bản đồ: online (xanh) / offline (đỏ)
    public function test_map_includes_offline_only_on_request_and_flags_online_status(): void
    {
        $on = $this->makeTeacher();
        $off = $this->makeTeacher();
        $stale = $this->makeTeacher();
        TeacherLocation::create(['teacher_id' => $on->teacherProfile->id, 'lat' => 10.77, 'lng' => 106.70, 'is_online' => true, 'updated_at' => now()]);
        TeacherLocation::create(['teacher_id' => $off->teacherProfile->id, 'lat' => 10.78, 'lng' => 106.71, 'is_online' => false, 'updated_at' => now()]);
        TeacherLocation::create(['teacher_id' => $stale->teacherProfile->id, 'lat' => 10.79, 'lng' => 106.72, 'is_online' => true, 'updated_at' => now()->subHour()]);

        // Mặc định API vẫn chỉ trả gia sư online (không đổi hành vi cũ)
        $this->getJson('/api/teacher-locations')->assertOk()->assertJsonCount(1)->assertJsonPath('0.is_online_now', true);

        $all = $this->getJson('/api/teacher-locations?include_offline=1')->assertOk()->assertJsonCount(3);
        $byTeacher = collect($all->json())->keyBy('teacher_id');
        $this->assertTrue($byTeacher[$on->teacherProfile->id]['is_online_now']);
        $this->assertFalse($byTeacher[$off->teacherProfile->id]['is_online_now']);
        $this->assertFalse($byTeacher[$stale->teacherProfile->id]['is_online_now']); // vị trí quá cũ => offline, không mặc định online

        // Công tắc cấu hình: tắt => không bao giờ lộ gia sư ngoại tuyến
        config(['giasu.map_show_offline' => false]);
        $this->getJson('/api/teacher-locations?include_offline=1')->assertOk()->assertJsonCount(1);
    }

    public function test_home_stats_count_only_online_teachers_even_when_map_has_offline_markers(): void
    {
        $on = $this->makeTeacher();
        $off = $this->makeTeacher();
        TeacherLocation::create(['teacher_id' => $on->teacherProfile->id, 'lat' => 10.77, 'lng' => 106.70, 'is_online' => true, 'updated_at' => now()]);
        TeacherLocation::create(['teacher_id' => $off->teacherProfile->id, 'lat' => 10.78, 'lng' => 106.71, 'is_online' => false, 'updated_at' => now()]);

        $res = $this->get('/')->assertOk();
        $res->assertSee('id="stat-online-teachers">1<', false);
        $res->assertViewHas('teacherLocations', fn ($l) => $l->count() === 2);
        $res->assertViewHas('onlineTeacherIds', fn ($ids) => $ids === [$on->teacherProfile->id]);

        // Lưới gia sư thay cho bản đồ: cả 2 gia sư công khai đều có thẻ (ít hơn 10 nên không bị cắt ngẫu nhiên),
        // nhưng chỉ gia sư đang online mới có nhãn "Đang online".
        $grid = $this->elementHtml($res->getContent(), 'home-tutor-grid');
        $this->assertSame(2, substr_count($grid, 'data-tutor-card'));
        $this->assertSame(1, substr_count($grid, 'class="ts-card__online"'));
    }

    // ------------------------------------------------------------------ Cộng đồng
    public function test_community_search_role_filter_and_sort(): void
    {
        $student = $this->makeStudent(['full_name' => 'Lan Học Sinh']);
        $teacher = $this->makeTeacher(userAttrs: ['full_name' => 'Thầy Gia Sư']);
        $p1 = Post::create(['author_id' => $student->id, 'content' => 'Mẹo học Toán hiệu quả', 'status' => 'approved']);
        $p2 = Post::create(['author_id' => $teacher->id, 'content' => 'Kinh nghiệm dạy Vật lý', 'status' => 'approved']);
        Post::create(['author_id' => $student->id, 'content' => 'Toán chờ duyệt không hiện', 'status' => 'pending']);
        $p2->likes()->attach($student->id);

        $this->get('/community?q=Toán')->assertOk()->assertSee('Mẹo học Toán hiệu quả')->assertDontSee('Kinh nghiệm dạy Vật lý')->assertDontSee('Toán chờ duyệt không hiện');
        $this->get('/community?q=Thầy Gia')->assertOk()->assertSee('Kinh nghiệm dạy Vật lý')->assertDontSee('Mẹo học Toán');
        $this->get('/community?role=student')->assertOk()->assertSee('Mẹo học Toán hiệu quả')->assertDontSee('Kinh nghiệm dạy Vật lý');
        $this->get('/community?role=teacher')->assertOk()->assertSee('Kinh nghiệm dạy Vật lý')->assertDontSee('Mẹo học Toán');
        $this->get('/community?q=zzzkhongco')->assertOk()->assertSee('Không tìm thấy bài viết phù hợp');

        // sắp xếp theo lượt thích: p2 (1 like) lên trước p1 dù p1 mới hơn
        $html = $this->get('/community?sort=likes')->assertOk()->getContent();
        $this->assertLessThan(strpos($html, 'Mẹo học Toán hiệu quả'), strpos($html, 'Kinh nghiệm dạy Vật lý'));

        // ký tự đặc biệt của LIKE không phá truy vấn
        $this->get('/community?q=%25_')->assertOk();
        $this->assertNotNull($p1);
    }

    public function test_community_guest_sees_login_prompt_and_member_sees_composer(): void
    {
        $this->get('/community')->assertOk()->assertSee('Đăng nhập để chia sẻ')->assertSee('Hôm nay, bạn đã học được điều gì?')->assertDontSee('name="content"', false);
        $this->actingAs($this->makeStudent())->get('/community')->assertOk()->assertSee('name="content"', false)->assertSee('Bài viết được duyệt trước khi hiển thị');
        $this->get('/community')->assertSee(route('achievements'), false); // CTA sang bảng thành tích
    }

    // ------------------------------------------------------------------ Thành tích: Top 3 + 15 hàng
    public function test_achievements_board_has_top3_then_up_to_15_without_duplicates(): void
    {
        // 25 học sinh, học sinh thứ i có (26 - i) thành tích đã duyệt => không hòa điểm
        foreach (range(1, 25) as $i) {
            $s = $this->makeStudent(['full_name' => sprintf('HS%02d Test', $i)]);
            foreach (range(1, 26 - $i) as $n) {
                StudentAchievement::create(['student_id' => $s->id, 'level' => "TT{$n}", 'status' => 'approved', 'reviewed_at' => now()]);
            }
        }

        $res = $this->get('/achievements')->assertOk()->assertViewHas('studentPodium')->assertViewHas('studentList');
        $podium = $res->viewData('studentPodium');
        $list = $res->viewData('studentList');
        $this->assertCount(3, $podium);
        $this->assertCount(15, $list);
        $this->assertSame(['HS01 Test', 'HS02 Test', 'HS03 Test'], $podium->pluck('full_name')->all());
        $this->assertSame(4, $list->first()->rank);
        $this->assertSame([], $podium->pluck('id')->intersect($list->pluck('id'))->all(), 'Top 3 và 15 người tiếp theo không trùng nhau');

        $html = $res->getContent();
        $this->assertSame(15, substr_count($html, 'class="ach-row"'));
        $this->assertStringNotContainsString('HS19 Test', $html); // người thứ 19 nằm ngoài 18 vị trí
    }

    public function test_achievements_default_tab_is_teacher_and_both_boards_render_real_data(): void
    {
        $t = $this->makeTeacher(['rating_avg_month' => 4.8], ['full_name' => 'Cô Xếp Hạng']);
        $s = $this->makeStudent(['full_name' => 'Em Có Thành Tích']);
        StudentAchievement::create(['student_id' => $s->id, 'level' => 'X', 'status' => 'approved', 'reviewed_at' => now()]);

        $res = $this->get('/achievements')->assertOk()
            ->assertSee('Cô Xếp Hạng')->assertSee('Em Có Thành Tích')
            ->assertSee('data-rank-teacher="'.$t->teacherProfile->id.'"', false)
            ->assertSee('data-rank-student="'.$s->id.'"', false);
        $res->assertViewHas('activeTab', 'teacher');
        $this->get('/achievements?tab=student')->assertViewHas('activeTab', 'student');
        $this->get('/achievements?tab=bậy')->assertViewHas('activeTab', 'teacher');
    }

    public function test_achievements_empty_state_without_fake_people(): void
    {
        $html = $this->get('/achievements?tab=student')->assertOk()->assertSee('Chưa có học sinh nào được duyệt thành tích.')->getContent();
        $this->assertStringNotContainsString('class="ach-row"', $html);
    }

    // ------------------------------------------------------------------ Form vinh danh đã được gỡ
    public function test_honor_form_is_removed_but_board_still_works(): void
    {
        $student = $this->makeStudent(['full_name' => 'Trần Học Sinh']);

        foreach ([null, $student, $this->admin] as $who) {
            $this->asGuest();
            $res = $who ? $this->actingAs($who)->get('/achievements') : $this->get('/achievements');
            $res->assertOk()->assertDontSee('id="honor-form"', false)->assertDontSee('name="evidence_image"', false)
                ->assertDontSee('Gửi yêu cầu vinh danh')->assertSee('Bảng')->assertSee('id="ach-board"', false);
        }

        $this->asGuest();
        $this->actingAs($student)->post('/achievements', ['level' => 'x'])->assertStatus(405);
    }

    public function test_evidence_image_is_private_to_admin_and_never_leaks_in_public_json(): void
    {
        Storage::fake('local');
        $student = $this->makeStudent(['email' => 'hs-secret@example.com']);
        $path = UploadedFile::fake()->image('e.jpg')->store('achievement-evidence');
        $a = StudentAchievement::create(['student_id' => $student->id, 'level' => 'Khác', 'description' => str_repeat('x', 40), 'evidence_image_path' => $path, 'status' => 'approved', 'reviewed_at' => now()]);

        $pub = $this->asGuest()->getJson('/api/achievements/public')->assertOk();
        $this->assertStringNotContainsString('achievement-evidence', $pub->getContent());
        $this->assertStringNotContainsString('evidence_image_path', $pub->getContent());

        $this->asGuest()->get("/api/admin/achievements/{$a->id}/evidence-image")->assertStatus(401);
        $this->as($student)->get("/api/admin/achievements/{$a->id}/evidence-image")->assertStatus(403);
        $this->as($this->admin)->getJson('/api/admin/achievements?status=approved')->assertJsonPath('data.0.has_evidence_image', true);
        $this->as($this->admin)->get("/api/admin/achievements/{$a->id}/evidence-image")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $none = StudentAchievement::create(['student_id' => $student->id, 'level' => 'Khác', 'status' => 'pending']);
        $this->as($this->admin)->get("/api/admin/achievements/{$none->id}/evidence-image")->assertStatus(404);
    }

    // ------------------------------------------------------------------ Animation: hook tối thiểu có mặt, không phụ thuộc thư viện
    public function test_reveal_hooks_present_and_no_extra_animation_library(): void
    {
        $home = $this->get('/')->assertOk()->assertSee('js/reveal.js', false)->assertSee('data-reveal="fade-up"', false)->assertSee('data-reveal="fade-right"', false)->assertSee('data-reveal="fade-left"', false);
        $this->assertStringNotContainsString('aos', strtolower($home->getContent()));
        $this->assertStringContainsString('reveal-failsafe', $this->get('/community')->getContent());
    }
}