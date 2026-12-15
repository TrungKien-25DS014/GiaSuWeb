<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Post;
use App\Models\PostAttachment;
use App\Services\CommunityPostService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CommunityController extends Controller
{
    private const REACTIONS = ['like', 'love', 'haha', 'wow', 'sad', 'angry'];

    // GET /community/posts — FR-9: chỉ bài đã được Admin duyệt (công khai)
    public function index(Request $request)
    {
        $viewer = $request->user('sanctum');

        $posts = Post::with(['author:id,full_name,avatar_url,role', 'attachments'])
            ->withCount($this->reactionCounts())
            ->when($viewer, fn ($q) => $q
                ->withExists(['likes as liked_by_me' => fn ($l) => $l->where('users.id', $viewer->id)])
                ->with(['likes' => fn ($likes) => $likes->where('users.id', $viewer->id)]))
            ->where('status', 'approved')
            ->latest()
            ->paginate($this->perPage($request, 10));

        $posts->getCollection()->each(fn (Post $post) => $post->setAttribute(
            'my_reaction',
            $request->user('sanctum') ? $post->likes->first()?->pivot->reaction : null
        ));

        return response()->json($posts);
    }

    // POST /community/posts — bài mới ở trạng thái pending chờ duyệt
    public function store(Request $request, CommunityPostService $posts)
    {
        [$data, $files] = $this->validatedPost($request);
        $post = $posts->create($request->user(), trim((string) ($data['content'] ?? '')), $files);

        return response()->json($post, 201);
    }

    // Bài của chính mình (mọi trạng thái) để theo dõi trạng thái duyệt
    public function mine(Request $request)
    {
        return response()->json(Post::with('attachments')->where('author_id', $request->user()->id)->latest()->paginate($this->perPage($request, 10)));
    }

    public function update(Request $request, Post $post, CommunityPostService $posts)
    {
        abort_unless($post->author_id === $request->user()->id, 403);
        [$data, $files] = $this->validatedPost($request, $post);
        $post = $posts->update($post, $request->user(), trim((string) ($data['content'] ?? '')), $files, $data['remove_attachments'] ?? []);

        return response()->json($post);
    }

    public function destroy(Request $request, Post $post, CommunityPostService $posts)
    {
        $posts->delete($post, $request->user());

        return response()->noContent();
    }

    public function attachment(Request $request, PostAttachment $attachment)
    {
        $post = $attachment->post;
        $viewer = $request->user('sanctum') ?? $request->user();
        $canViewPrivate = $viewer && $viewer->isActive()
            && ($viewer->id === $post->author_id || $viewer->role === 'admin');
        abort_unless(
            $post->status === 'approved' || $canViewPrivate,
            404
        );
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        $path = Storage::disk('local')->path($attachment->path);
        $headers = ['X-Content-Type-Options' => 'nosniff'];

        return $attachment->is_image
            ? response()->file($path, $headers)
            : response()->download($path, $attachment->original_name, $headers);
    }

    public function comments(Request $request, Post $post)
    {
        abort_if($post->status !== 'approved', 404);

        return response()->json(
            $post->comments()->with('author:id,full_name,avatar_url,role')->oldest()->paginate($this->perPage($request, 20))
        );
    }

    public function comment(Request $request, Post $post)
    {
        abort_if($post->status !== 'approved', 404);

        $data = $request->validate(['content' => 'required|string|min:1|max:2000']);

        $comment = Comment::create([
            'post_id' => $post->id,
            'author_id' => $request->user()->id,
            'content' => $data['content'],
        ]);

        return response()->json($comment->load('author:id,full_name,avatar_url,role'), 201);
    }

    // Bấm thích / bỏ thích
    public function toggleLike(Request $request, Post $post)
    {
        abort_if($post->status !== 'approved', 404);

        $result = $post->likes()->toggle($request->user()->id);

        return response()->json([
            'liked' => count($result['attached']) > 0,
            'likes_count' => $post->likes()->count(),
        ]);
    }

    public function react(Request $request, Post $post)
    {
        abort_if($post->status !== 'approved', 404);
        $data = $request->validate(['reaction' => 'nullable|in:'.implode(',', self::REACTIONS)]);
        $reaction = $data['reaction'] ?? null;
        $current = $post->likes()->where('users.id', $request->user()->id)->first();

        if ($reaction === null || $current?->pivot->reaction === $reaction) {
            $post->likes()->detach($request->user()->id);
            $reaction = null;
        } else {
            $post->likes()->syncWithoutDetaching([$request->user()->id => ['reaction' => $reaction]]);
        }

        return response()->json([
            'reaction' => $reaction,
            'reactions_count' => $post->likes()->count(),
        ]);
    }

    private function validatedPost(Request $request, ?Post $post = null): array
    {
        $validator = Validator::make($request->all(), [
            'content' => 'nullable|string|min:3|max:5000',
            'attachments' => 'nullable|array|max:10',
            'attachments.*' => 'file|mimes:jpg,jpeg,png,webp,pdf,docx,xlsx,pptx|max:10240',
            'remove_attachments' => 'nullable|array|max:10',
            'remove_attachments.*' => 'uuid',
        ]);
        $data = $validator->validate();
        $files = array_values(array_filter($request->file('attachments', [])));
        $removeIds = $data['remove_attachments'] ?? [];
        $existingCount = $post?->attachments()->count() ?? 0;
        $remainingCount = $existingCount - count(array_unique($removeIds)) + count($files);

        if ($remainingCount > 10) {
            throw ValidationException::withMessages(['attachments' => 'Mỗi bài đăng tối đa 10 tệp đính kèm.']);
        }
        if (trim((string) ($data['content'] ?? '')) === '' && $remainingCount === 0) {
            throw ValidationException::withMessages(['content' => 'Bài đăng cần nội dung hoặc ít nhất một tệp đính kèm.']);
        }

        return [$data, $files];
    }

    private function reactionCounts(): array
    {
        $counts = ['comments', 'likes'];
        foreach (self::REACTIONS as $reaction) {
            $counts['likes as reaction_'.$reaction.'_count'] = fn ($likes) => $likes->where('post_likes.reaction', $reaction);
        }

        return $counts;
    }
}
