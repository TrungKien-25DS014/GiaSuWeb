<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    // GET /api/notifications — phân trang theo tài khoản, có thể lọc thông báo chưa đọc
    public function index(Request $request)
    {
        $page = $request->user()->notifications()
            ->when($request->boolean('unread'), fn ($query) => $query->unread())
            ->orderByDesc('id')
            ->paginate($this->perPage($request, 15))
            ->withQueryString();

        return response()->json([
            ...$page->toArray(),
            'unread_count' => $request->user()->notifications()->unread()->count(),
        ]);
    }

    // POST /api/notifications/{id}/read
    public function markRead(Request $request, string $id)
    {
        $notification = $request->user()->notifications()->where('id', $id)->firstOrFail();
        if (! $notification->read_at) {
            $notification->update(['read_at' => now()]);
        }

        return response()->json($notification);
    }

    // POST /api/notifications/read-all
    public function markAllRead(Request $request)
    {
        $request->user()->notifications()->unread()->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
