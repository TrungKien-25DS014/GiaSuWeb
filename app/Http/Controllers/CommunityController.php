<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use App\Services\PublicContentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

    // POST /community/posts — bài mới ở trạng thái pending chờ duyệt
    public function store(Request $request)
    {
        $data = $request->validate(['content' => 'required|string|min:3|max:5000']);

        Post::create(['author_id' => $request->user()->id, 'content' => $data['content'], 'status' => 'pending']);

        return redirect()->route($this->returnRoute($request), $this->returnFilters($request))
            ->with('success', 'Đã gửi bài đăng, chờ Admin duyệt trước khi hiển thị.');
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
