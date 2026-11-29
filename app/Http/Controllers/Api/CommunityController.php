<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Post;
use Illuminate\Http\Request;

class CommunityController extends Controller
{
    // GET /community/posts — FR-9: chỉ bài đã được Admin duyệt (công khai)
    public function index(Request $request)
    {
        $viewer = $request->user('sanctum');

        $posts = Post::with('author:id,full_name,avatar_url,role')
            ->withCount(['comments', 'likes'])
            ->when($viewer, fn ($q) => $q->withExists(['likes as liked_by_me' => fn ($l) => $l->where('users.id', $viewer->id)]))
            ->where('status', 'approved')
            ->latest()
            ->paginate($this->perPage($request, 10));

        return response()->json($posts);
    }

    // POST /community/posts — bài mới ở trạng thái pending chờ duyệt
    public function store(Request $request)
    {
        $data = $request->validate(['content' => 'required|string|min:3|max:5000']);

        $post = Post::create(['author_id' => $request->user()->id, 'content' => $data['content'], 'status' => 'pending']);

        return response()->json($post, 201);
    }

    // Bài của chính mình (mọi trạng thái) để theo dõi trạng thái duyệt
    public function mine(Request $request)
    {
        return response()->json(Post::where('author_id', $request->user()->id)->latest()->paginate($this->perPage($request, 10)));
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
}
