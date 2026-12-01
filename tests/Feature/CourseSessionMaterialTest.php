<?php

namespace Tests\Feature;

use App\Models\CourseSessionMaterial;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CourseSessionMaterialTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_teacher_uploads_lists_deletes_and_students_download_session_materials(): void
    {
        $teacher = $this->makeTeacher();
        $course = $this->makeCourse($teacher);
        $session = $course->sessions->first();

        $created = $this->as($teacher)->postJson("/api/course-sessions/{$session->id}/materials", [
            'file' => UploadedFile::fake()->create('Bai tap.pdf', 32, 'application/pdf'),
        ])->assertCreated()
            ->assertJsonPath('original_name', 'Bai tap.pdf')
            ->assertJsonPath('mime_type', 'application/pdf');

        $material = CourseSessionMaterial::findOrFail($created->json('id'));
        $storedPath = "session-materials/{$session->id}/{$material->stored_name}";
        Storage::disk('local')->assertExists($storedPath);
        $this->assertArrayNotHasKey('stored_name', $created->json());

        $student = $this->makeStudent();
        $pending = $this->registerAs($student, $course);
        $this->as($student)->getJson("/api/course-sessions/{$session->id}/materials")->assertForbidden();
        $this->getJson("/api/course-session-materials/{$material->id}/download")->assertForbidden();

        $this->as($teacher)->getJson("/api/course-sessions/{$session->id}/materials")->assertOk()->assertJsonCount(1);
        $active = $this->enrollActive($this->makeStudent(), $course);
        $this->as($active->student)->getJson("/api/course-sessions/{$session->id}/materials")->assertOk()->assertJsonCount(1);
        $download = $this->get("/api/course-session-materials/{$material->id}/download")->assertOk();
        $this->assertStringContainsString('attachment', $download->headers->get('content-disposition'));
        $this->assertStringContainsString('Bai tap.pdf', $download->headers->get('content-disposition'));

        $otherTeacher = $this->makeTeacher();
        $otherCourse = $this->makeCourse($otherTeacher);
        $otherEnrollment = $this->enrollActive($this->makeStudent(), $otherCourse);
        $this->as($otherEnrollment->student)->getJson("/api/course-sessions/{$session->id}/materials")->assertForbidden();
        $this->getJson("/api/course-session-materials/{$material->id}/download")->assertForbidden();

        $this->as($otherTeacher)->deleteJson("/api/course-sessions/{$session->id}/materials/{$material->id}")->assertForbidden();
        $this->asGuest()->getJson("/api/course-sessions/{$session->id}/materials")->assertUnauthorized();
        $this->get("/api/course-session-materials/{$material->id}/download")->assertUnauthorized();

        $this->as($teacher)->deleteJson("/api/course-sessions/{$session->id}/materials/{$material->id}")->assertOk();
        Storage::disk('local')->assertMissing($storedPath);
        $this->assertNull(CourseSessionMaterial::find($material->id));

        $this->assertSame('pending_confirmation', $pending->fresh()->status);
    }

    public function test_session_material_upload_rejects_bad_extension_mime_and_files_over_20_mib(): void
    {
        $teacher = $this->makeTeacher();
        $course = $this->makeCourse($teacher);
        $session = $course->sessions->first();
        $url = "/api/course-sessions/{$session->id}/materials";

        $this->as($teacher)->postJson($url, [
            'file' => UploadedFile::fake()->create('script.exe', 10, 'application/octet-stream'),
        ])->assertUnprocessable();
        $this->as($teacher)->postJson($url, [
            'file' => UploadedFile::fake()->create('fake.pdf', 10, 'text/plain'),
        ])->assertUnprocessable();
        $this->as($teacher)->postJson($url, [
            'file' => UploadedFile::fake()->create('large.pdf', 20481, 'application/pdf'),
        ])->assertUnprocessable();

        $this->assertDatabaseCount('course_session_materials', 0);
    }

    public function test_teacher_and_student_live_pages_keep_their_existing_routes_and_role_specific_material_actions(): void
    {
        $teacher = $this->makeTeacher();
        $course = $this->makeCourse($teacher);
        $session = $course->sessions->first();

        $this->as($teacher)->get(route('teacher.courses.sessions.live', [$course->id, $session->id]))
            ->assertOk()
            ->assertSee('PHÒNG LIVE')
            ->assertSee('Tải tài liệu lên')
            ->assertSee('Đang kết nối…');

        $student = $this->makeStudent();
        $enrollment = $this->enrollActive($student, $course);
        $this->as($student)->get(route('student.courses.show', $enrollment->id))
            ->assertOk()
            ->assertSee('PHÒNG LIVE')
            ->assertSee('Lấy tài liệu')
            ->assertSee('student-course-detail__layout', false)
            ->assertSee('student-course-detail__side', false)
            ->assertSee('id="materials-list"', false)
            ->assertSee('id="sessions-timeline"', false)
            ->assertSee('id="next-session-block"', false)
            ->assertDontSee('data-course-detail-tab', false)
            ->assertDontSee('Tải tài liệu lên');
    }

}
