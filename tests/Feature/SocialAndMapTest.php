<?php

namespace Tests\Feature;

use App\Models\LiveSession;
use App\Models\Post;
use App\Models\TeacherLocation;
use Tests\TestCase;

class SocialAndMapTest extends TestCase
{
    // ------------------------------------------------------------------ Bản đồ gia sư

    public function test_teacher_updates_location_as_single_upserted_row(): void
    {
        $t = $this->makeTeacher();

        $this->as($t)->putJson('/api/teacher-locations', ['lat' => 10.77, 'lng' => 106.70, 'is_online' => true])->assertOk();
        $this->as($t)->putJson('/api/teacher-locations', ['lat' => 10.80, 'lng' => 106.72, 'is_online' => true])->assertOk();

        $this->assertSame(1, TeacherLocation::count());
        $this->assertSame(10.80, TeacherLocation::first()->lat);

        $this->as($t)->putJson('/api/teacher-locations', ['lat' => 100, 'lng' => 106, 'is_online' => true])->assertStatus(422);
        $this->as($t)->putJson('/api/teacher-locations', ['lat' => 10, 'lng' => 106])->assertStatus(422);
        $this->as($this->makeStudent())->putJson('/api/teacher-locations', ['lat' => 10, 'lng' => 106, 'is_online' => true])->assertStatus(403);
        $this->as($this->makeTeacher(['review_status' => 'pending']))->putJson('/api/teacher-locations', ['lat' => 10, 'lng' => 106, 'is_online' => true])->assertStatus(403);
    }

    public function test_map_shows_only_online_fresh_approved_active_teachers_without_private_data(): void
    {
        $show = $this->makeTeacher(userAttrs: ['email' => 'map-secret@example.com']);
        $offline = $this->makeTeacher();
        $suspended = $this->makeTeacher(userAttrs: ['status' => 'suspended']);
        $unapproved = $this->makeTeacher(['review_status' => 'pending']);
        $stale = $this->makeTeacher();
        $this->makeCourse($show, attrs: ['subject' => 'Toán']);

        foreach ([[$show, true], [$offline, false], [$suspended, true], [$unapproved, true], [$stale, true]] as [$teacher, $online]) {
            TeacherLocation::create(['teacher_id' => $teacher->teacherProfile->id, 'lat' => 10.77, 'lng' => 106.70, 'is_online' => $online, 'updated_at' => now()]);
        }
        TeacherLocation::where('teacher_id', $stale->teacherProfile->id)->update(['updated_at' => now()->subHour()]);

        $res = $this->getJson('/api/teacher-locations')->assertOk();
        $this->assertCount(1, $res->json());
        $this->assertSame($show->teacherProfile->id, $res->json('0.teacher_id'));
        $this->assertSame('Toán', $res->json('0.teacher.courses.0.subject'));
        foreach (['map-secret@example.com', 'bank_account'] as $leak) {
            $this->assertStringNotContainsString($leak, $res->getContent());
        }
    }

    public function test_map_filters_subject_rating_live_and_radius(): void
    {
        $near = $this->makeTeacher(['rating_avg_month' => 4.8]);
        $far = $this->makeTeacher(['rating_avg_month' => 3.5]);
        $this->makeCourse($near, attrs: ['subject' => 'Vật lý']);
        $courseFar = $this->makeCourse($far, attrs: ['subject' => 'Hóa học']);
        TeacherLocation::create(['teacher_id' => $near->teacherProfile->id, 'lat' => 10.7769, 'lng' => 106.7009, 'is_online' => true, 'updated_at' => now()]);
        TeacherLocation::create(['teacher_id' => $far->teacherProfile->id, 'lat' => 21.0285, 'lng' => 105.8542, 'is_online' => true, 'updated_at' => now()]); // Hà Nội

        $this->getJson('/api/teacher-locations')->assertJsonCount(2);
        $this->getJson('/api/teacher-locations?subject=Hóa')->assertJsonCount(1)->assertJsonPath('0.teacher_id', $far->teacherProfile->id);
        $this->getJson('/api/teacher-locations?min_rating=4.5')->assertJsonCount(1)->assertJsonPath('0.teacher_id', $near->teacherProfile->id);
        $this->getJson('/api/teacher-locations?lat=10.78&lng=106.70&radius_km=20')->assertJsonCount(1)->assertJsonPath('0.teacher_id', $near->teacherProfile->id);
        $this->getJson('/api/teacher-locations?lat=10.78&lng=106.70&radius_km=2000')->assertJsonCount(2);

        // live_now: chỉ gia sư đang có phiên live mở
        $this->getJson('/api/teacher-locations?live_now=1')->assertJsonCount(0);
        LiveSession::create(['course_session_id' => $courseFar->sessions[0]->id, 'room_id' => 'r', 'started_at' => now()]);
        $this->getJson('/api/teacher-locations?live_now=1')->assertJsonCount(1)->assertJsonPath('0.is_live', true);
    }

    // ------------------------------------------------------------------ Cộng đồng

    public function test_post_rejection_notifies_the_author_once(): void
    {
        $author = $this->makeStudent();
        $post = $author->posts()->create(['content' => 'Bài cần duyệt', 'status' => 'pending']);
        $endpoint = "/api/admin/posts/{$post->id}/reject";

        $this->as($this->admin)->postJson($endpoint)->assertOk()->assertJsonPath('status', 'rejected');
        $this->postJson($endpoint)->assertConflict();
        $notifications = $author->notifications()->where('type', 'post.rejected');
        $this->assertSame(1, $notifications->count());
        $this->assertSame(route('community.mine'), $notifications->first()->link_url);
    }

    public function test_post_lifecycle_pending_approval_public_visibility(): void
    {
        $student = $this->makeStudent(['email' => 'author-secret@example.com']);

        $id = $this->as($student)->postJson('/api/community/posts', ['content' => 'Chia sẻ kinh nghiệm học Toán'])->assertCreated()->assertJsonPath('status', 'pending')->json('id');
        $this->getJson('/api/community/posts')->assertJsonCount(0, 'data');   // chưa duyệt: không hiện công khai
        $this->as($student)->getJson('/api/community/my-posts')->assertJsonPath('total', 1);

        $this->as($student)->postJson("/api/admin/posts/{$id}/approve")->assertStatus(403);
        $this->as($this->admin)->getJson('/api/admin/posts')->assertOk()->assertJsonPath('total', 1);
        $this->as($this->admin)->postJson("/api/admin/posts/{$id}/approve")->assertOk()->assertJsonPath('status', 'approved');

        $res = $this->asGuest()->getJson('/api/community/posts')->assertOk();
        $this->assertSame($id, $res->json('data.0.id'));
        $this->assertStringNotContainsString('author-secret@example.com', $res->getContent());
        $this->assertSame($student->full_name, $res->json('data.0.author.full_name'));

        $this->as($this->admin)->postJson("/api/admin/posts/{$id}/reject")->assertOk();
        $this->asGuest()->getJson('/api/community/posts')->assertJsonCount(0, 'data');
    }

    public function test_comments_and_likes_only_on_approved_posts(): void
    {
        $student = $this->makeStudent();
        $approved = Post::create(['author_id' => $student->id, 'content' => 'Bài đã duyệt', 'status' => 'approved']);
        $pending = Post::create(['author_id' => $student->id, 'content' => 'Bài chờ duyệt', 'status' => 'pending']);
        $other = $this->makeStudent();

        $this->as($other)->postJson("/api/community/posts/{$approved->id}/comments", ['content' => 'Hay quá!'])->assertCreated()
            ->assertJsonPath('author.full_name', $other->full_name);
        $this->as($other)->postJson("/api/community/posts/{$approved->id}/comments", ['content' => ''])->assertStatus(422);
        $this->as($other)->postJson("/api/community/posts/{$pending->id}/comments", ['content' => 'x'])->assertStatus(404);

        $this->as($other)->postJson("/api/community/posts/{$approved->id}/like")->assertOk()->assertJson(['liked' => true, 'likes_count' => 1]);
        $this->as($this->makeStudent())->postJson("/api/community/posts/{$approved->id}/like")->assertJson(['likes_count' => 2]);
        $this->as($other)->postJson("/api/community/posts/{$approved->id}/like")->assertJson(['liked' => false, 'likes_count' => 1]);
        $this->as($other)->postJson("/api/community/posts/{$pending->id}/like")->assertStatus(404);

        $list = $this->as($other)->getJson('/api/community/posts')->assertOk();
        $this->assertSame(1, $list->json('data.0.comments_count'));
        $this->assertSame(1, $list->json('data.0.likes_count'));
        $this->assertFalse((bool) $list->json('data.0.liked_by_me'));

        $this->asGuest()->getJson("/api/community/posts/{$approved->id}/comments")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/community/posts/{$pending->id}/comments")->assertStatus(404);
        $this->postJson("/api/community/posts/{$approved->id}/like")->assertStatus(401);
    }

    // ------------------------------------------------------------------ Thành tích

    public function test_achievement_submission_review_and_public_board(): void
    {
        $student = $this->makeStudent();
        $teacher = $this->makeTeacher();
        $desc = str_repeat('Đạt giải nhất cuộc thi Toán cấp thành phố. ', 2);

        $this->as($student)->postJson('/api/achievements', ['level' => 'Giải nhất', 'description' => 'quá ngắn'])->assertStatus(422);
        // level phải thuộc StudentAchievement::EVIDENCE_TYPES (đồng bộ với form web — BUG-13 của audit)
        $this->as($student)->postJson('/api/achievements', ['level' => 'Giải nhất', 'description' => $desc])->assertStatus(422)->assertJsonValidationErrors('level');
        $id = $this->as($student)->postJson('/api/achievements', [
            'level' => 'Giải thưởng / cuộc thi', 'description' => $desc, 'evidence_url' => 'https://example.com/anh.jpg', 'teacher_id' => $teacher->teacherProfile->id,
        ])->assertCreated()->assertJsonPath('status', 'pending')->json('id');
        $this->as($student)->postJson('/api/achievements', ['level' => 'Khác'])->assertCreated();

        $this->getJson('/api/achievements/public')->assertJsonCount(0, 'data');

        $this->as($teacher)->postJson('/api/achievements', ['level' => 'x'])->assertStatus(403);
        $this->as($teacher)->postJson("/api/admin/achievements/{$id}/approve")->assertStatus(403);
        $this->as($this->admin)->getJson('/api/admin/achievements')->assertJsonPath('total', 2);
        $this->as($this->admin)->postJson("/api/admin/achievements/{$id}/approve")->assertOk()->assertJsonPath('status', 'approved');

        $pub = $this->asGuest()->getJson('/api/achievements/public')->assertOk();
        $this->assertCount(1, $pub->json('data'));
        $this->assertSame($student->full_name, $pub->json('data.0.student.full_name'));
        $this->assertStringNotContainsString($student->email, $pub->getContent());

        $this->as($student)->getJson('/api/achievements')->assertJsonPath('total', 2);
        $this->as($this->admin)->postJson("/api/admin/achievements/{$id}/reject")->assertOk()->assertJsonPath('status', 'rejected');
        $this->asGuest()->getJson('/api/achievements/public')->assertJsonCount(0, 'data');
    }
}
