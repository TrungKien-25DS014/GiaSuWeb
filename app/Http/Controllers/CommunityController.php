<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use App\Models\PostAttachment;
use App\Services\CommunityPostService;
use App\Services\PublicContentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CommunityController extends Controller
{
    // GET /community — FR-9: bài đã được Admin duyệt (công khai). Học sinh/gia sư/admin đăng nhập mới đăng bài.
    public function index(Request $request, PublicContentService $content)
    {
        $user = $request->user();
        $isAdminPage = $request->routeIs('admin.community');
        $query = $request->query('q');

        $filters = [
            'q' => is_string($query) ? trim($query) : '',
            'role' => in_array($request->query('role'), ['student', 'teacher'], true) ? $request->query('role') : '',
            'sort' => in_array($request->query('sort'), ['likes', 'comments'], true) ? $request->query('sort') : 'latest',
        ];

        return view($isAdminPage ? 'admin.community' : 'community.index', [
            'filters' => $filters,
            'posts' => $content->approvedPosts(10, $user, $filters),
            'myPosts' => $user ? Post::where('author_id', $user->id)->latest()->limit(5)->get() : collect(),
            'isAdminPage' => $isAdminPage,
            'communityRoute' => $isAdminPage ? 'admin.community' : 'community',
            'communityStats' => $isAdminPage ? [
                'posts' => Post::where('status', 'approved')->count(),
                'likes' => DB::table('post_likes')
                    ->whereIn('post_id', Post::where('status', 'approved')->select('id'))
                    ->count(),
                'comments' => Comment::whereHas('post', fn ($query) => $query->where('status', 'approved'))->count(),
                'pending' => Post::where('status', 'pending')->count(),
                'my_posts' => Post::where('author_id', $user?->id)->count(),
            ] : null,
        ]);
    }

    public function mine(Request $request)
    {
        return view('community.mine', [
            'posts' => Post::with('attachments')
                ->where('author_id', $request->user()->id)
                ->latest()
                ->paginate(10),
        ]);
    }

    public function edit(Request $request, Post $post)
    {
        abort_unless($post->author_id === $request->user()->id, 403);

        return view('community.edit', ['post' => $post->load('attachments')]);
    }

    // POST /community/posts — bài mới ở trạng thái pending chờ duyệt
    public function store(Request $request, CommunityPostService $posts)
    {
        [$data, $files] = $this->validatedPost($request);
        $posts->create($request->user(), trim((string) ($data['content'] ?? '')), $files);

        return redirect()->route($this->returnRoute($request), $this->returnFilters($request))
            ->with('success', 'Đã gửi bài đăng, chờ Admin duyệt trước khi hiển thị.');
    }

    public function update(Request $request, Post $post, CommunityPostService $posts)
    {
        abort_unless($post->author_id === $request->user()->id, 403);
        [$data, $files] = $this->validatedPost($request, $post);
        $posts->update($post, $request->user(), trim((string) ($data['content'] ?? '')), $files, $data['remove_attachments'] ?? []);

        return redirect()->route('community.mine')
            ->with('success', 'Bài đã cập nhật và được gửi Admin duyệt lại.');
    }

    public function destroy(Request $request, Post $post, CommunityPostService $posts)
    {
        $posts->delete($post, $request->user());

        return redirect()->route('community.mine')->with('success', 'Đã xóa bài đăng.');
    }

    public function showAttachment(Request $request, PostAttachment $attachment)
    {
        $post = $attachment->post;
        $viewer = $request->user();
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

    public function comment(Request $request, Post $post)
    {
        abort_if($post->status !== 'approved', 404);

        $data = $request->validate(['content' => 'required|string|min:1|max:2000']);

        Comment::create(['post_id' => $post->id, 'author_id' => $request->user()->id, 'content' => $data['content']]);

        return redirect()->to(route($this->returnRoute($request), $this->returnFilters($request)).'#post-'.$post->id)
            ->with('success', 'Đã gửi bình luận.');
    }

    public function toggleLike(Request $request, Post $post)
    {
        abort_if($post->status !== 'approved', 404);

        $post->likes()->toggle($request->user()->id);

        return redirect()->to(route($this->returnRoute($request), $this->returnFilters($request)).'#post-'.$post->id);
    }

    public function react(Request $request, Post $post)
    {
        abort_if($post->status !== 'approved', 404);
        $data = $request->validate(['reaction' => 'required|in:like,love,haha,wow,sad,angry']);
        $current = $post->likes()->where('users.id', $request->user()->id)->first();

        if ($current?->pivot->reaction === $data['reaction']) {
            $post->likes()->detach($request->user()->id);
        } else {
            $post->likes()->syncWithoutDetaching([$request->user()->id => ['reaction' => $data['reaction']]]);
        }

        return redirect()->to(route($this->returnRoute($request), $this->returnFilters($request)).'#post-'.$post->id);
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

    private function returnRoute(Request $request): string
    {
        return $request->user()?->role === 'admin' && $request->input('origin') === 'admin'
            ? 'admin.community'
            : 'community';
    }

    private function returnFilters(Request $request): array
    {
        $role = $request->input('role');
        $sort = $request->input('sort');
        $query = $request->input('q');
        $query = is_string($query) ? trim($query) : '';

        return array_filter([
            'q' => $query !== '' ? $query : null,
            'role' => in_array($role, ['student', 'teacher'], true) ? $role : null,
            'sort' => in_array($sort, ['likes', 'comments'], true) ? $sort : null,
        ], fn ($value) => $value !== null && $value !== '');
    }
}
