<?php

namespace Tests\Feature;

use App\Models\CourseMaterial;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class MaterialTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_teacher_uploads_document_and_video_and_external_link(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);

        $doc = $this->as($t)->postJson("/api/courses/{$course->id}/materials", [
            'type' => 'document', 'title' => 'Đề cương', 'file' => UploadedFile::fake()->create('de-cuong.pdf', 200, 'application/pdf'),
        ])->assertCreated();
        $doc->assertJsonPath('downloadable', true)->assertJsonPath('original_name', 'de-cuong.pdf');
        $this->assertArrayNotHasKey('file_path', $doc->json());
        Storage::disk('local')->assertExists(CourseMaterial::find($doc->json('id'))->file_path);

        $vid = $this->as($t)->postJson("/api/courses/{$course->id}/materials", [
            'type' => 'video', 'file' => UploadedFile::fake()->create('bai1.mp4', 500, 'video/mp4'),
        ])->assertCreated();
        $vid->assertJsonPath('downloadable', false);

        $this->as($t)->postJson("/api/courses/{$course->id}/materials", ['type' => 'video', 'file_url' => 'https://youtu.be/abc'])
            ->assertCreated()->assertJsonMissingPath('file_url');

        $this->assertSame(3, $course->materials()->count());
    }

    public function test_upload_validation(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $url = "/api/courses/{$course->id}/materials";

        $this->as($t)->postJson($url, ['type' => 'document'])->assertStatus(422);                                   // thiếu file/url
        $this->as($t)->postJson($url, ['type' => 'zzz', 'file_url' => 'https://a.com/x'])->assertStatus(422);
        $this->as($t)->postJson($url, ['type' => 'document', 'file' => UploadedFile::fake()->create('x.exe', 10)])->assertStatus(422);
        $this->as($t)->postJson($url, ['type' => 'video', 'file' => UploadedFile::fake()->create('x.pdf', 10)])->assertStatus(422);
        $this->as($t)->postJson($url, ['type' => 'document', 'file_url' => 'not a url'])->assertStatus(422);
    }

    public function test_student_cannot_access_materials_before_confirmation_or_after_rejection(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $course->materials()->create(['type' => 'document', 'title' => 'A', 'file_url' => 'https://cdn.example.com/secret.pdf']);
        $student = $this->makeStudent();

        // pending_confirmation (đã đăng ký nhưng gia sư chưa nhận)
        $e = $this->registerAs($this->makeStudent(), $course);
        $this->as($e->student)->getJson("/api/enrollments/{$e->id}/materials")->assertStatus(403);

        // rejected
        $this->as($t)->postJson("/api/enrollments/{$e->id}/reject")->assertOk();
        $this->as($e->student)->getJson("/api/enrollments/{$e->id}/materials")->assertStatus(403);
    }

    public function test_active_student_gets_signed_urls_and_can_stream_video_inline_and_download_document(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $this->as($t)->postJson("/api/courses/{$course->id}/materials", ['type' => 'document', 'title' => 'Đề', 'file' => UploadedFile::fake()->create('de.pdf', 20, 'application/pdf')]);
        $this->as($t)->postJson("/api/courses/{$course->id}/materials", ['type' => 'video', 'title' => 'V', 'file' => UploadedFile::fake()->create('v.mp4', 20, 'video/mp4')]);
        $this->as($t)->postJson("/api/courses/{$course->id}/materials", ['type' => 'document', 'title' => 'Link', 'file_url' => 'https://drive.example.com/x']);

        $student = $this->makeStudent();
        $e = $this->enrollActive($student, $course);

        $list = $this->as($student)->getJson("/api/enrollments/{$e->id}/materials")->assertOk()->json();
        $this->assertCount(3, $list);

        $byType = collect($list)->keyBy('title');
        $this->assertSame('https://drive.example.com/x', $byType['Link']['url']);

        $this->asGuest();
        $doc = $this->get($byType['Đề']['url'])->assertOk();
        $this->assertStringContainsString('attachment', $doc->headers->get('content-disposition'));

        $video = $this->get($byType['V']['url'])->assertOk();
        $this->assertStringContainsString('inline', $video->headers->get('content-disposition'));
        $this->assertStringNotContainsString('attachment', $video->headers->get('content-disposition'));
    }

    public function test_file_endpoint_rejects_missing_or_tampered_signatures_and_unauthorized_users(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $mat = $this->as($t)->postJson("/api/courses/{$course->id}/materials", ['type' => 'document', 'file' => UploadedFile::fake()->create('de.pdf', 20, 'application/pdf')])->json('id');

        $this->asGuest()->get("/api/materials/{$mat}/file")->assertStatus(403);                 // không ký
        $this->get("/api/materials/{$mat}/file?u={$t->id}&signature=abc")->assertStatus(403);   // ký giả

        // URL ký hợp lệ NHƯNG cấp cho người chưa có quyền => vẫn bị từ chối (kiểm tra lại quyền)
        $outsider = $this->makeStudent();
        $url = URL::temporarySignedRoute('materials.file', now()->addMinutes(5), ['material' => $mat, 'u' => $outsider->id]);
        $this->get($url)->assertStatus(403);

        // Chủ khóa học được xem
        $ownerUrl = URL::temporarySignedRoute('materials.file', now()->addMinutes(5), ['material' => $mat, 'u' => $t->id]);
        $this->get($ownerUrl)->assertOk();

        // Hết hạn chữ ký
        $this->travel(10)->minutes();
        $this->get($ownerUrl)->assertStatus(403);
    }

    public function test_abandoned_student_keeps_access_only_during_grace_period(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t, 6);
        $course->materials()->create(['type' => 'document', 'title' => 'A', 'file_url' => 'https://cdn.example.com/a.pdf']);
        $student = $this->makeStudent();
        $e = $this->enrollActive($student, $course);

        foreach (range(0, 3) as $i) {
            $this->travelTo($course->sessions[$i]->scheduled_at->copy()->addHours(4));
            $this->artisan('schedule:detect-missed-sessions');
        }
        $this->assertSame('abandoned', $e->fresh()->status);

        $this->as($student)->getJson("/api/enrollments/{$e->id}/materials")->assertOk();

        $this->travel(3)->months();
        $this->as($student)->getJson("/api/enrollments/{$e->id}/materials")->assertStatus(403);
    }

    public function test_teacher_lists_and_deletes_own_materials(): void
    {
        $t = $this->makeTeacher();
        $course = $this->makeCourse($t);
        $id = $this->as($t)->postJson("/api/courses/{$course->id}/materials", ['type' => 'document', 'file' => UploadedFile::fake()->create('a.pdf', 20, 'application/pdf')])->json('id');
        $path = CourseMaterial::find($id)->file_path;

        $this->as($t)->getJson("/api/courses/{$course->id}/materials")->assertOk()->assertJsonCount(1);
        $this->as($this->makeTeacher())->getJson("/api/courses/{$course->id}/materials")->assertStatus(403);

        $this->as($t)->deleteJson("/api/courses/{$course->id}/materials/{$id}")->assertOk();
        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, CourseMaterial::count());
    }
}
