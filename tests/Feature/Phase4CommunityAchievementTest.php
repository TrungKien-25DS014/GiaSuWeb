<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Phần 4 / R4: hai trang công khai Cộng đồng và Thành tích dùng chung khung/CSS đồng bộ, vẫn dựng đúng cho khách và mọi vai trò. */
class Phase4CommunityAchievementTest extends TestCase
{
    public function test_both_pages_render_for_guest_and_every_role_with_the_shared_stylesheet(): void
    {
        $viewers = [
            'khách' => null,
            'học sinh' => $this->makeStudent(),
            'gia sư' => $this->makeTeacher(),
            'admin' => $this->admin,
        ];

        foreach (['/community', '/achievements'] as $url) {
            foreach ($viewers as $label => $user) {
                $res = $user ? $this->actingAs($user)->get($url) : $this->get($url);
                $res->assertOk();
                $html = $res->getContent();
                $this->assertStringContainsString('css/community-ach.css', $html, "$url ($label) thiếu CSS đồng bộ");
                $this->assertStringContainsString('ca-page', $html, "$url ($label) thiếu lớp bọc ca-page");
                $this->assertStringContainsString('ca-hero', $html, "$url ($label) thiếu hero chung");
            }
        }
    }

    public function test_pages_keep_their_existing_features(): void
    {
        $this->get('/community')->assertOk()->assertSee('cm-layout', false)->assertSee('js/community.js', false);
        $this->get('/achievements')->assertOk()->assertSee('ach-switch', false)->assertSee('js/achievements.js', false);
        $this->actingAs($this->makeStudent())->get('/community')->assertOk()->assertSee('id="cm-composer"', false);
    }

    public function test_shared_stylesheet_is_scoped_and_does_not_touch_other_pages(): void
    {
        $this->get('/')->assertOk()->assertDontSee('community-ach.css', false);

        $css = file_get_contents(public_path('css/community-ach.css'));
        $this->assertStringContainsString('prefers-reduced-motion', $css);
        // Mọi rule phải nằm dưới .ca-page (hoặc 2 lớp main-content chỉ dành cho hai trang này) — chống làm hỏng trang khác.
        preg_match_all('/^([^\s@\/}{][^{]*)\{/m', $css, $m);
        foreach ($m[1] as $selectorList) {
            foreach (explode(',', $selectorList) as $sel) {
                $sel = trim($sel);
                if ($sel === '') {
                    continue;
                }
                $this->assertTrue(
                    str_starts_with($sel, '.ca-page') || str_starts_with($sel, '.main-content--community') || str_starts_with($sel, '.main-content--ach') || $sel === 'to' || $sel === 'from',
                    "Selector ngoài phạm vi hai trang: {$sel}"
                );
            }
        }
    }
}
