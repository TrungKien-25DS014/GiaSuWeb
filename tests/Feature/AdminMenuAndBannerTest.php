<?php

namespace Tests\Feature;

use App\Models\SiteBanner;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Menu Admin trên trang dùng chung + quản lý banner trang chủ (slot home). */
class AdminMenuAndBannerTest extends TestCase
{
    public function test_admin_menu_shows_on_shared_pages_only_for_admin(): void
    {
        foreach (['/achievements', '/community'] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('admin-bar', false)
                ->assertSee(route('admin.users'), false)->assertSee(route('admin.banners'), false)->assertSee('aria-current="page"', false);
            $this->asGuest();

            foreach ([$this->makeStudent(), $this->makeTeacher(), null] as $who) {
                $res = $who ? $this->actingAs($who)->get($url) : $this->get($url);
                $res->assertOk()->assertDontSee('admin-bar', false)->assertDontSee(route('admin.users'), false);
                $this->asGuest();
            }
        }
        // Sidebar trang quản trị đánh dấu mục đang chọn
        $this->actingAs($this->admin)->get('/admin/users')->assertSee('sidebar-nav__link--active', false);
    }

    public function test_home_banner_crud_toggle_order_and_display(): void
    {
        Storage::fake('public');
        $img = fn ($n = 'b.jpg') => UploadedFile::fake()->image($n, 1200, 400);

        // Chưa có banner: trang chủ vẫn chạy, không in khối banner
        $this->get('/')->assertOk()->assertDontSee('id="home-banners"', false);

        $this->actingAs($this->admin)->get('/admin/banners')->assertOk()->assertSee('Trang chủ');
        $this->actingAs($this->admin)->post('/admin/banners/home/items', ['image' => $img('a.jpg'), 'title' => 'Banner A', 'link_url' => 'https://example.com/a', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/admin/banners/home/items', ['image' => $img('b.png'), 'title' => 'Banner B', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(2, SiteBanner::where('slot', 'home')->count());
        [$a, $b] = SiteBanner::where('slot', 'home')->orderBy('sort_order')->get()->all();

        $student = $this->makeStudent();

        // Khách chưa đăng nhập không thấy khối banner trang chủ; người dùng đã đăng nhập thấy bình thường
        $this->asGuest();
        $this->get('/')->assertOk()->assertDontSee('id="home-banners"', false);
        $html = $this->actingAs($student)->get('/')->assertOk()->assertSee('id="home-banners"', false)->assertSee('https://example.com/a', false)->getContent();
        $this->assertStringContainsString('alt="Banner B"', $html);

        // Đổi thứ tự: B lên trước A
        $this->actingAs($this->admin)->patch(route('admin.banners.items.move', $b), ['direction' => 'up'])->assertRedirect();
        $this->assertSame([$b->id, $a->id], SiteBanner::where('slot', 'home')->orderBy('sort_order')->pluck('id')->all());
        $html = $this->actingAs($student)->get('/')->getContent();
        $this->assertLessThan(strpos($html, 'alt="Banner A"'), strpos($html, 'alt="Banner B"'));

        // Tắt hiển thị => không hiện, bật lại => hiện
        $this->actingAs($this->admin)->patch(route('admin.banners.items.toggle', $a))->assertRedirect();
        $this->assertFalse($a->fresh()->is_active);
        $this->actingAs($student)->get('/')->assertDontSee('alt="Banner A"', false)->assertSee('alt="Banner B"', false);
        $this->actingAs($this->admin)->patch(route('admin.banners.items.toggle', $a))->assertRedirect();
        $this->assertTrue($a->fresh()->is_active);

        // Sửa tiêu đề + thay ảnh: file cũ bị xóa vì không còn banner nào dùng
        $old = $a->fresh()->image_path;
        $this->actingAs($this->admin)->post(route('admin.banners.items.update', $a), ['title' => 'A mới', 'image' => $img('c.jpg'), 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('A mới', $a->fresh()->title);
        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($a->fresh()->image_path);

        // Xóa: file bị xóa, trang chủ vẫn chạy
        $path = $b->image_path;
        $this->actingAs($this->admin)->delete(route('admin.banners.items.destroy', $b))->assertRedirect();
        $this->assertNull(SiteBanner::find($b->id));
        Storage::disk('public')->assertMissing($path);
        $this->asGuest();
        $this->get('/')->assertOk();
    }

    public function test_banner_upload_validation_and_permissions(): void
    {
        Storage::fake('public');

        $bad = $this->actingAs($this->admin)->post('/admin/banners/home/items', ['image' => UploadedFile::fake()->create('x.php', 10, 'application/x-php')]);
        $bad->assertSessionHasErrorsIn('new-home', 'image');
        $this->actingAs($this->admin)->post('/admin/banners/home/items', ['image' => UploadedFile::fake()->image('small.jpg', 300, 100)])->assertSessionHasErrorsIn('new-home', 'image');
        $this->actingAs($this->admin)->post('/admin/banners/home/items', ['image' => UploadedFile::fake()->image('ok.jpg', 1200, 400), 'link_url' => 'javascript:alert(1)'])->assertSessionHasErrorsIn('new-home', 'link_url');
        $this->assertSame(0, SiteBanner::where('slot', 'home')->count());

        // slot 'home' không dùng route thay-ảnh-đơn; slot đơn không dùng route nhiều banner
        $this->actingAs($this->admin)->post('/admin/banners/home', ['image' => UploadedFile::fake()->image('a.jpg', 1200, 400)])->assertNotFound();
        $this->actingAs($this->admin)->post('/admin/banners/tutor_list/items', ['image' => UploadedFile::fake()->image('a.jpg', 1200, 400)])->assertNotFound();

        // Giới hạn số banner
        foreach (range(1, SiteBanner::MAX_PER_MULTI_SLOT) as $i) {
            $this->actingAs($this->admin)->post('/admin/banners/home/items', ['image' => UploadedFile::fake()->image("$i.jpg", 1200, 400)])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->admin)->post('/admin/banners/home/items', ['image' => UploadedFile::fake()->image('over.jpg', 1200, 400)])->assertSessionHas('error');
        $this->assertSame(SiteBanner::MAX_PER_MULTI_SLOT, SiteBanner::where('slot', 'home')->count());

        // Quyền
        $banner = SiteBanner::where('slot', 'home')->first();
        foreach ([$this->makeStudent(), $this->makeTeacher()] as $u) {
            $this->actingAs($u)->post('/admin/banners/home/items', ['image' => UploadedFile::fake()->image('z.jpg', 1200, 400)])->assertRedirect();
            $this->actingAs($u)->patch(route('admin.banners.items.toggle', $banner))->assertRedirect();
            $this->actingAs($u)->delete(route('admin.banners.items.destroy', $banner))->assertRedirect();
            $this->asGuest();
        }
        $this->assertSame(SiteBanner::MAX_PER_MULTI_SLOT, SiteBanner::where('slot', 'home')->count());
        $this->assertTrue($banner->fresh()->is_active);
        $this->post('/admin/banners/home/items', [])->assertRedirect(route('login'));
    }

    public function test_existing_single_slots_still_work_and_shared_file_is_kept(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin)->post('/admin/banners/tutor_list', ['image' => UploadedFile::fake()->image('t.jpg', 1200, 400)])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/admin/banners/tutor_list', ['image' => UploadedFile::fake()->image('t2.jpg', 1200, 400)])->assertSessionHasNoErrors();
        $this->assertSame(1, SiteBanner::where('slot', 'tutor_list')->count());
        $this->assertNotNull(SiteBanner::urlFor('tutor_list'));
        $this->actingAs($this->admin)->delete('/admin/banners/tutor_list')->assertRedirect();
        $this->assertNull(SiteBanner::forSlot('tutor_list'));
    }

    public function test_migrations_are_additive_only(): void
    {
        foreach (['2026_10_17_000001_add_presence_and_course_review_columns.php', '2026_10_17_000002_extend_site_banners_for_home_slot.php'] as $f) {
            $code = file_get_contents(database_path('migrations/'.$f));
            $this->assertStringNotContainsString('dropIfExists', $code);
            $this->assertStringNotContainsString('->truncate(', $code);
            $this->assertStringNotContainsString('delete()', $code);
        }
    }
}
