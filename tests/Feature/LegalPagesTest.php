<?php

namespace Tests\Feature;

use App\Models\SystemConfig;
use Tests\TestCase;

/** R2: Điều khoản dịch vụ / Chính sách bảo mật. */
class LegalPagesTest extends TestCase
{
    public function test_terms_and_privacy_pages_render_with_toc_and_core_facts(): void
    {
        $this->get('/terms')->assertOk()
            ->assertSee('Điều khoản dịch vụ')
            ->assertSee('Mục lục')
            ->assertSee('id="terms-1"', false)
            ->assertSee('LiveKit')
            ->assertSee('xóa tự động khi khóa học kết thúc')
            ->assertSee('không có chức năng thanh toán')
            ->assertSee('không thu, không giữ và không chia tiền');

        $this->get('/privacy')->assertOk()
            ->assertSee('Chính sách bảo mật')
            ->assertSee('id="privacy-1"', false)
            ->assertSee('Google Gemini')
            ->assertSee('Amazon S3')
            ->assertSee('khu vực riêng tư');
    }

    public function test_documents_never_mention_refunds_or_tuition_or_specific_laws(): void
    {
        foreach (['/terms', '/privacy'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            foreach (['hoàn tiền', 'học phí', 'Nghị định', 'GDPR'] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $html, "$url không được chứa '$forbidden'");
            }
        }
    }

    public function test_placeholders_are_visible_until_configured(): void
    {
        config(['giasu.legal' => ['entity' => null, 'contact_email' => null, 'effective_date' => null]]);
        $this->get('/terms')->assertSee('[EMAIL LIÊN HỆ]', false)->assertSee('[TÊN ĐƠN VỊ]', false)->assertSee('[NGÀY HIỆU LỰC]', false);

        config(['giasu.legal' => ['entity' => 'Nhóm Đồ án 99', 'contact_email' => 'lienhe@example.com', 'effective_date' => '01/12/2026']]);
        $this->get('/privacy')->assertSee('lienhe@example.com')->assertSee('Nhóm Đồ án 99')->assertDontSee('[EMAIL LIÊN HỆ]', false);
    }

    public function test_rules_in_terms_follow_system_config(): void
    {
        SystemConfig::setValue('abandon_threshold', '7');
        $this->get('/terms')->assertSee('vượt 7 buổi');
    }

    public function test_fragment_is_content_only_for_the_modal(): void
    {
        $this->get('/terms?fragment=1')->assertOk()->assertSee('id="terms-1"', false)->assertDontSee('<html', false);
        $this->get('/privacy?fragment=1')->assertOk()->assertSee('id="privacy-1"', false)->assertDontSee('<html', false);
    }

    public function test_register_page_modal_and_footer_use_real_links_not_hash(): void
    {
        $page = $this->get('/register')->assertOk();
        $page->assertSee('href="'.route('legal.terms').'"', false)->assertSee('data-legal-open="terms"', false)
            ->assertSee('data-legal-open="privacy"', false)->assertSee('id="legal-overlay"', false)
            ->assertSee('aria-modal="true"', false);
        $this->assertStringNotContainsString('<a href="#" class="link-underline">Điều khoản', $page->getContent());

        $home = $this->get('/')->assertOk();
        $home->assertSee('class="site-footer__link" data-legal-open="terms"', false)
            ->assertSee('class="site-footer__link" data-legal-open="privacy"', false)
            ->assertSee('data-legal-open="terms" target="_blank"', false); // chữ trong modal đăng ký trên trang chủ cũng là liên kết thật
    }
}
