<?php

namespace App\Http\Middleware;

use App\Services\UserSuspensionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kiểm tra trạng thái tài khoản và duyệt hồ sơ gia sư trên cả phiên/token đã cấp.
 * - /api/*: trả 403 JSON.
 * - Trang web: đăng xuất khỏi session và đưa về trang đăng nhập kèm thông báo.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $message = $user && ! $user->isActive()
            ? app(UserSuspensionService::class)->noticeFor($user)
            : $user?->teacherApprovalMessage();

        if ($message) {
            if ($request->hasSession() && Auth::guard('web')->check()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $message], 403);
            }

            return redirect()->route('login')->withErrors(['email' => $message]);
        }

        return $next($request);
    }
}
