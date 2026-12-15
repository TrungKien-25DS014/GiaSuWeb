<?php

namespace Tests\Feature;

use App\Models\Post;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CommunityGroupTest extends TestCase
{
    public function test_student_can_create_a_moderated_post_with_private_image_and_document_attachments(): void
    {
        Storage::fake('local');
        $student = $this->makeStudent();

        $response = $this->as($student)->postJson('/api/community/posts', [
            'content' => 'Chia sẻ tài liệu học tập',
            'attachments' => [
                $this->tinyPng(),
                UploadedFile::fake()->createWithContent('bai-tap.pdf', '%PDF-1.4 test'),
            ],
        ])->assertCreated()
            ->assertJsonPath('status', 'pending')
            ->assertJsonCount(2, 'attachments');

        $post = Post::with('attachments')->findOrFail($response->json('id'));
        $this->assertSame(2, $post->attachments->count());
        foreach ($post->attachments as $attachment) {
            Storage::disk('local')->assertExists($attachment->path);
            $this->assertArrayNotHasKey('path', $attachment->toArray());
            $this->asGuest()->get($attachment->url)->assertNotFound();
        }

        $this->as($this->admin)->postJson("/api/admin/posts/{$post->id}/approve")->assertOk();
        $image = $post->attachments->firstWhere('mime_type', 'image/png');
        $this->asGuest()->get($image->url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_community_upload_validation_and_post_attachment_limit_are_enforced(): void
    {
        $student = $this->makeStudent();

        $this->as($student)->postJson('/api/community/posts', [
            'content' => 'Tệp không hỗ trợ',
            'attachments' => [UploadedFile::fake()->createWithContent('script.txt', 'not allowed')],
        ])->assertUnprocessable();

        $this->as($student)->postJson('/api/community/posts', [
            'content' => 'Ảnh vượt dung lượng',
            'attachments' => [UploadedFile::fake()->create('large.png', 10241, 'image/png')],
        ])->assertUnprocessable();

        $this->as($student)->postJson('/api/community/posts', [
            'content' => '',
            'attachments' => array_fill(0, 11, $this->tinyPng()),
        ])->assertUnprocessable();

        $this->as($student)->postJson('/api/community/posts', ['content' => '   '])
            ->assertUnprocessable()->assertJsonValidationErrors('content');
    }

    public function test_owners_can_edit_and_delete_posts_and_edits_return_to_moderation(): void
    {
        Storage::fake('local');
        $author = $this->makeStudent();
        $other = $this->makeStudent();
        $post = Post::create(['author_id' => $author->id, 'content' => 'Bài đã duyệt', 'status' => 'approved']);
        $attachment = $post->attachments()->create([
            'path' => 'community/'.$post->id.'/old.png',
            'original_name' => 'old.png',
            'mime_type' => 'image/png',
            'size' => 10,
        ]);
        Storage::disk('local')->put($attachment->path, 'old');

        $this->as($other)->putJson("/api/community/posts/{$post->id}", ['content' => 'Không phải chủ bài'])
            ->assertForbidden();
        $this->as($other)->deleteJson("/api/community/posts/{$post->id}")->assertForbidden();

        $this->as($author)->putJson("/api/community/posts/{$post->id}", [
            'content' => 'Nội dung đã chỉnh sửa',
            'remove_attachments' => [$attachment->id],
        ])->assertOk()->assertJsonPath('status', 'pending');
        $this->assertDatabaseMissing('post_attachments', ['id' => $attachment->id]);
        Storage::disk('local')->assertMissing('community/'.$post->id.'/old.png');

        $newAttachment = $post->fresh()->attachments()->create([
            'path' => 'community/'.$post->id.'/new.png',
            'original_name' => 'new.png',
            'mime_type' => 'image/png',
            'size' => 10,
        ]);
        Storage::disk('local')->put($newAttachment->path, 'new');
        $this->as($author)->deleteJson("/api/community/posts/{$post->id}")->assertNoContent();
        $this->assertDatabaseMissing('posts', ['id' => $post->id]);
        Storage::disk('local')->assertMissing('community/'.$post->id.'/new.png');
    }

    public function test_members_can_change_or_remove_a_reaction_on_an_approved_post(): void
    {
        $author = $this->makeStudent();
        $member = $this->makeStudent();
        $post = Post::create(['author_id' => $author->id, 'content' => 'Bài cộng đồng', 'status' => 'approved']);

        $this->as($member)->postJson("/api/community/posts/{$post->id}/reaction", ['reaction' => 'love'])
            ->assertOk()->assertJson(['reaction' => 'love', 'reactions_count' => 1]);
        $this->as($member)->getJson('/api/community/posts')->assertJsonPath('data.0.my_reaction', 'love');
        $this->as($member)->postJson("/api/community/posts/{$post->id}/reaction", ['reaction' => 'love'])
            ->assertOk()->assertJson(['reaction' => null, 'reactions_count' => 0]);
        $this->as($member)->postJson("/api/community/posts/{$post->id}/reaction", ['reaction' => 'invalid'])
            ->assertUnprocessable();
    }

    public function test_community_feed_and_owner_post_management_render_attachments(): void
    {
        Storage::fake('local');
        $author = $this->makeStudent();
        $post = Post::create([
            'author_id' => $author->id,
            'content' => 'Bài chia sẻ kèm hình',
            'status' => 'approved',
        ]);
        $attachment = $post->attachments()->create([
            'path' => 'community/'.$post->id.'/image.png',
            'original_name' => 'image.png',
            'mime_type' => 'image/png',
            'size' => 10,
        ]);
        Storage::disk('local')->put($attachment->path, 'image');

        $this->get('/community')->assertOk()
            ->assertSee('Bài chia sẻ kèm hình')
            ->assertSee('image.png')
            ->assertSee('community/attachments/'.$attachment->id, false);
        $this->actingAs($author)->get('/community/my-posts')->assertOk()->assertSee('Đã duyệt');
        $this->actingAs($author)->get("/community/posts/{$post->id}/edit")
            ->assertOk()->assertSee('image.png');
    }
}
