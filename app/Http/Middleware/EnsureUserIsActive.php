<?php

namespace App\Http\Middleware;

use App\Services\UserSuspensionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chặn ngay cả khi phiên/token còn hạn: tài khoản bị khóa/cấm giữa chừng không được tiếp tục sử dụng.
 * - /api/*: trả 403 JSON.
 * - Trang web: đăng xuất khỏi session và đưa về trang đăng nhập kèm thông báo.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->status !== 'active') {
            // Nội dung đúng với nguyên nhân: khóa admin (thời hạn + lý do / vĩnh viễn), khóa rating hay cấm.
            $message = app(UserSuspensionService::class)->noticeFor($user);

            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $message], 403);
            }

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => $message]);
        }

        return $next($request);
    }
}
