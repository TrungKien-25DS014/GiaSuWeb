<?php

namespace Tests;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\SystemConfig;
use App\Models\TeacherProfile;
use App\Models\User;
use Database\Seeders\SystemConfigSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // LiveKit giả cho mọi test: thiếu cấu hình thì API live trả 503 (BUG-09), nên test cần cấu hình + HTTP giả (không gọi mạng thật).
        config([
            'services.livekit.host' => 'https://livekit.test', 'services.livekit.api_key' => 'test-key', 'services.livekit.api_secret' => 'test-secret',
            'services.livekit.s3_bucket' => null,
        ]);
        Http::fake(['livekit.test/*' => Http::response([], 200)]);

        (new SystemConfigSeeder)->run();
        $this->admin = User::factory()->admin()->create(['email' => 'admin@test.local']);
    }

    // ---------------------------------------------------------------- Factories nhanh

    /** PNG 1x1 hợp lệ (MIME thật = image/png) để thử upload mà không cần GD. */
    protected function tinyPng(string $name = 'anh.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='
        ));
    }

    /** Các trường bắt buộc thêm khi đăng ký gia sư qua web (R3). */
    protected function teacherRegistrationFields(array $override = []): array
    {
        return array_merge([
            'bio' => str_repeat('Tôi là gia sư tận tâm. ', 4),
            'experience' => 'Hai năm dạy kèm Toán cấp 3 tại trung tâm.',
            'cv' => $this->tinyPng('cv.png'),
        ], $override);
    }

    protected function makeStudent(array $attrs = []): User
    {
        return User::factory()->create($attrs);
    }

    protected function makeTeacher(array $profile = [], array $userAttrs = []): User
    {
        $user = User::factory()->teacher()->create($userAttrs);
        $user->teacherProfile()->create(array_merge([
            'review_status' => 'approved',
        ], $profile));

        return $user->load('teacherProfile');
    }

    /** Tạo khóa học published với n buổi cách nhau 1 tuần, buổi đầu sau $firstInDays ngày. */
    protected function makeCourse(User|TeacherProfile $teacher, int $n = 5, array $attrs = [], int $firstInDays = 7): Course
    {
        $profile = $teacher instanceof User ? $teacher->teacherProfile : $teacher;

        $course = Course::create(array_merge([
            'teacher_id' => $profile->id,
            'subject' => 'Luyện đề Toán 12',
            'description' => 'Mô tả',
            'num_live_sessions' => $n,
            'status' => 'published',
        ], $attrs));

        foreach (range(0, $n - 1) as $i) {
            $course->sessions()->create([
                'session_no' => $i + 1,
                'scheduled_at' => now()->addDays($firstInDays + 7 * $i)->setTime(19, 0),
                'status' => 'scheduled',
            ]);
        }

        return $course->fresh('sessions');
    }

    /**
     * Trả về HTML của MỘT phần tử theo id (vd 'home-feed', 'home-tutor-grid') để assert trong đúng khối DOM,
     * không bị ảnh hưởng bởi các khối khác của trang (vd lưới gia sư ngẫu nhiên có thể chứa cùng tên gia sư).
     */
    protected function elementHtml(string $html, string $id): string
    {
        $previous = libxml_use_internal_errors(true);
        $doc = new \DOMDocument;
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $node = (new \DOMXPath($doc))->query(sprintf('//*[@id="%s"]', $id))->item(0);
        $this->assertNotNull($node, "Không tìm thấy phần tử #{$id} trong trang");

        return $doc->saveHTML($node);
    }

    protected function as(User $user): static
    {
        Sanctum::actingAs($user, ['*']);

        return $this;
    }

    /** Bỏ đăng nhập (actingAs của Sanctum là "dính" trong suốt test). */
    protected function asGuest(): static
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');

        return $this;
    }

    // ---------------------------------------------------------------- Đăng ký khóa học

    /** Học sinh đăng ký khóa học => enrollment ở trạng thái pending_confirmation (chờ gia sư). */
    protected function registerAs(User $student, Course $course): Enrollment
    {
        $res = $this->as($student)->postJson('/api/enrollments', ['course_id' => $course->id])->assertCreated();

        return Enrollment::findOrFail($res->json('id'));
    }

    /** Đăng ký + gia sư xác nhận => enrollment active. */
    protected function enrollActive(User $student, Course $course): Enrollment
    {
        $enrollment = $this->registerAs($student, $course);
        $this->as($course->teacher->user)->postJson("/api/enrollments/{$enrollment->id}/confirm")->assertOk();

        return $enrollment->fresh();
    }

    protected function setConfig(string $key, $value): void
    {
        SystemConfig::setValue($key, (string) $value);
    }
}