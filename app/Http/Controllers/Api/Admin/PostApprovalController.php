<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Post;
use Illuminate\Http\Request;

class PostApprovalController extends Controller
{
    // FR-22: kiểm duyệt bài cộng đồng
    public function index(Request $request)
    {
        $request->validate(['status' => 'nullable|in:pending,approved,rejected']);

        return response()->json(
            Post::with('author:id,full_name,avatar_url,role')
                ->where('status', $request->query('status', 'pending'))
                ->oldest()
                ->paginate($this->perPage($request))
        );
    }

    public function approve(Post $post)
    {
        abort_if($post->status === 'approved', 409, 'Bài đăng đã được duyệt trước đó');
        $post->update(['status' => 'approved']);

        return response()->json($post);
    }

    public function reject(Post $post)
    {
        abort_if($post->status === 'rejected', 409, 'Bài đăng đã bị từ chối trước đó');
        $post->update(['status' => 'rejected']);

        return response()->json($post);
    }
}
