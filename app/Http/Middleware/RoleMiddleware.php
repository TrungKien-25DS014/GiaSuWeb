<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dùng trong routes: ->middleware('role:teacher') hoặc ->middleware('role:admin,teacher')
 *
 * - Request JSON/AJAX (/api/*): trả 403 JSON như trước.
 * - Request trang web: chưa đăng nhập -> về trang đăng nhập; sai vai trò -> về trang chủ đúng vai trò của họ.
 */
class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user && in_array($user->role, $roles, true)) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => 'Bạn không có quyền truy cập chức năng này'], 403);
        }

        if (! $user) {
            return redirect()->guest(route('login'));
        }

        return redirect()->route(self::homeRouteFor($user->role))
            ->with('error', 'Bạn không có quyền truy cập trang này.');
    }

    /** Tên route "trang chủ" tương ứng với từng vai trò. */
    public static function homeRouteFor(?string $role): string
    {
        return match ($role) {
            'student' => 'student.dashboard',
            'teacher' => 'teacher.dashboard',
            'admin' => 'admin.dashboard',
            default => 'home',
        };
    }
}
