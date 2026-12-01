<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\NoStoreAuthenticatedPages;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\TrackPresence;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(NoStoreAuthenticatedPages::class);
        // Alias dùng trong routes: ->middleware('role:teacher'), ->middleware('active')
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'active' => EnsureUserIsActive::class,
            'presence' => TrackPresence::class,
        ]);

        // Các request AJAX /api/* xuất phát từ chính website này (cùng host) dùng SESSION + CSRF của Laravel,
        // không còn Bearer token trong localStorage. Bearer token (Sanctum) vẫn dùng được cho client bên ngoài / test.
        $middleware->statefulApi();

        // Rate limit mặc định cho toàn bộ /api (limiter "api" khai báo trong AppServiceProvider)
        $middleware->throttleApi('api');

        // Chưa đăng nhập vào trang web -> chuyển tới trang đăng nhập; đã đăng nhập mà vào trang khách -> về trang của vai trò
        $middleware->redirectGuestsTo(fn (Request $request) => route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => route(RoleMiddleware::homeRouteFor($request->user()?->role)));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Mọi request tới /api/* luôn nhận JSON, kể cả khi client không gửi header Accept
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e) => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => 'Chưa đăng nhập hoặc token đã hết hạn'], 401);
            }

            return redirect()->guest(route('login'));
        });

        // Route-model-binding thất bại ném NotFoundHttpException: che tên model nội bộ (chỉ với /api)
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Không tìm thấy dữ liệu yêu cầu'], 404);
            }
        });
    })->create();
