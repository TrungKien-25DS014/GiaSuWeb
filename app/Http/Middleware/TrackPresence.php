<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ghi nhận "hoạt động gần nhất" (users.last_seen_at) của người đang đăng nhập, tối đa 1 lần/60 giây/người
 * để không ghi DB ở mọi request. "Online" = last_seen_at còn trong config('giasu.presence_minutes') phút.
 */
class TrackPresence
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $user = $request->user();
        if ($user && (! $user->last_seen_at || $user->last_seen_at->lt(now()->subSeconds(60)))) {
            // Không dùng ->update() trên model để khỏi đổi updated_at và không kích hoạt event.
            User::whereKey($user->id)->toBase()->update(['last_seen_at' => now()]);
        }

        return $response;
    }
}
