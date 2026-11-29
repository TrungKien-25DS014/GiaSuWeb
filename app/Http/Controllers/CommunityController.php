<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use App\Services\PublicContentService;
use Illuminate\Http\Request;

class CommunityController extends Controller
{
    // GET /community — FR-9: bài đã được Admin duyệt (công khai). Học sinh/gia sư/admin đăng nhập mới đăng bài.
    public function index(Request $request, PublicContentService $content)
    {
        $user = $request->user();

        $filters = [
            'q' => $request->query('q'),
            'role' => $request->query('role'),
            'sort' => $request->query('sort'),
        ];

        return view('community.index', [
            'filters' => [
                'q' => trim((string) $filters['q']),
                'role' => in_array($filters['role'], ['student', 'teacher'], true) ? $filters['role'] : '',
                'sort' => in_array($filters['sort'], ['likes', 'comments'], true) ? $filters['sort'] : 'latest',
            ],
            'posts' => $content->approvedPosts(10, $user, $filters),
            'myPosts' => $user ? Post::where('author_id', $user->id)->latest()->limit(5)->get() : collect(),
        ]);
    }

    // POST /community/posts — bài mới ở trạng thái pending chờ duyệt
    public function store(Request $request)
    {
        $data = $request->validate(['content' => 'required|string|min:3|max:5000']);

        Post::create(['author_id' => $request->user()->id, 'content' => $data['content'], 'status' => 'pending']);

        return redirect()->route('community')->with('success', 'Đã gửi bài đăng, chờ Admin duyệt trước khi hiển thị.');
    }

    public function comment(Request $request, Post $post)
    {
        abort_if($post->status !== 'approved', 404);

        $data = $request->validate(['content' => 'required|string|min:1|max:2000']);

        Comment::create(['post_id' => $post->id, 'author_id' => $request->user()->id, 'content' => $data['content']]);

        return redirect()->to(route('community').'#post-'.$post->id)->with('success', 'Đã gửi bình luận.');
    }

    public function toggleLike(Request $request, Post $post)
    {
        abort_if($post->status !== 'approved', 404);

        $post->likes()->toggle($request->user()->id);

        return redirect()->to(route('community').'#post-'.$post->id);
    }
}
