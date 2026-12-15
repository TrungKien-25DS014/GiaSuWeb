<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PostApprovalController extends Controller
{
    // FR-22: kiểm duyệt bài cộng đồng
    public function index(Request $request)
    {
        $request->validate(['status' => 'nullable|in:pending,approved,rejected']);

        return response()->json(
            Post::with(['author:id,full_name,avatar_url,role', 'attachments'])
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

    public function reject(Post $post, NotificationService $notifications)
    {
        $post = DB::transaction(function () use ($post, $notifications) {
            $post = Post::whereKey($post->id)->lockForUpdate()->firstOrFail();
            abort_if($post->status === 'rejected', 409, 'Bài đăng đã bị từ chối trước đó');
            $post->update(['status' => 'rejected']);

            $notifications->notify($post->author, 'post.rejected', 'Bài viết của bạn đã bị từ chối',
                'Bạn có thể xem lại bài viết trong mục Bài viết của tôi.', route('community.mine'));

            return $post;
        });

        return response()->json($post);
    }
}
