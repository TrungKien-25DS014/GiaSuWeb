<?php

namespace Tests\Feature;

use App\Models\TeacherDocument;
use Tests\TestCase;

/** Khung hồ sơ gia sư dùng chung (R2): quyền riêng tư của dữ liệu công khai + các trang nạp đúng module dùng chung. */
class TutorProfilePanelTest extends TestCase
{
    public function test_public_profile_api_never_exposes_private_fields_and_only_approved_public_certificates(): void
    {
        $teacher = $this->makeTeacher(['bio' => 'Gia sư Toán tận tâm.'], [
            'full_name' => 'Cô Hoa', 'email' => 'co.hoa.bi.mat@test.local', 'phone' => '0909123456', 'birth_year' => 1988,
        ]);
        $profile = $teacher->teacherProfile;
        $doc = fn (array $a) => TeacherDocument::create(array_merge([
            'teacher_id' => $profile->id, 'type' => 'certificate', 'original_name' => 'c.png', 'path' => 'x/c.png', 'mime_type' => 'image/png', 'size' => 1,
        ], $a));
        $doc(['display_text' => 'IELTS 7.5', 'is_public' => true, 'review_status' => 'approved']);
        $doc(['display_text' => 'Chưa duyệt', 'is_public' => true, 'review_status' => 'pending']);
        $doc(['display_text' => 'Không công khai', 'is_public' => false, 'review_status' => 'approved']);
        $doc(['type' => 'id_card', 'display_text' => 'CCCD 0123456789', 'is_public' => true, 'review_status' => 'approved']);

        $res = $this->asGuest()->getJson("/api/teachers/{$profile->id}")->assertOk();

        $this->assertSame(['IELTS 7.5'], $res->json('certificates'));
        $body = $res->getContent();
        foreach (['co.hoa.bi.mat@test.local', '0909123456', 'birth_year', 'CCCD', 'Chưa duyệt', 'Không công khai'] as $secret) {
            $this->assertStringNotContainsString($secret, $body, "Không được lộ: {$secret}");
        }
    }

    public function test_shared_profile_view_module_is_loaded_by_every_panel_page(): void
    {
        $student = $this->makeStudent();
        $teacher = $this->makeTeacher();

        // Khách: trang chủ + /tutors
        $this->asGuest()->get('/')->assertOk()->assertSee('js/tutor-profile-view.js', false)->assertSee('id="tp-cta"', false);
        $this->asGuest()->get('/tutors')->assertOk()->assertSee('js/tutor-profile-view.js', false)->assertSee('id="tp-cta"', false);

        // Học sinh: trang chủ học sinh (canEnroll = true)
        $this->actingAs($student)->get('/student')->assertOk()
            ->assertSee('js/tutor-profile-view.js', false)->assertSee('id="tp-cta"', false)->assertSee('"canEnroll":true', false);

        // Gia sư: dashboard dùng cùng module và cùng vùng nút hành động
        $this->actingAs($teacher)->get('/teacher')->assertOk()
            ->assertSee('js/tutor-profile-view.js', false)->assertSee('id="tp-cta"', false);
    }

    public function test_student_home_links_to_schedule_from_hero_and_menu(): void
    {
        $this->actingAs($this->makeStudent())->get('/student')->assertOk()
            ->assertSee('href="'.route('student.schedule').'"', false)
            ->assertSee('Xem thời khóa biểu');
    }
}
