<?php

namespace App\Providers;

use App\Models\Enrollment;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use App\Mail\ResetPasswordMail;
use App\Support\PublicStorageLink;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Tự bảo đảm public/storage tồn tại để ảnh banner/khóa học (disk public) tải được ngay cả khi quên `storage:link`.
        // Tắt bằng GIASU_AUTO_STORAGE_LINK=false (vd khi hosting đã tự tạo liên kết). Bỏ qua khi chạy test.
        if (config('giasu.auto_storage_link', true) && ! $this->app->runningUnitTests()
            && PublicStorageLink::ensure() === 'failed') {
            Log::warning('Không tạo được public/storage. Hãy chạy: php artisan storage:link (ảnh banner sẽ không hiển thị nếu thiếu liên kết này).');
        }

        // Phân trang dùng class .pagination có sẵn trong components.css (không cần Tailwind)
        Paginator::defaultView('vendor.pagination.site');

        View::composer('components.navbar', function ($view): void {
            $user = auth()->user();
            $teacher = $user?->role === 'teacher' ? $user->teacherProfile : null;
            $pendingEnrollmentCount = $teacher
                ? Enrollment::awaitingTeacher()
                    ->whereHas('course', fn ($query) => $query->where('teacher_id', $teacher->id)->visibleToTeacher())
                    ->count()
                : 0;

            $view->with('navPendingEnrollmentCount', $pendingEnrollmentCount);
        });

        // Giới hạn chung cho /api: 120 req/phút / người dùng (hoặc IP nếu chưa đăng nhập)
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));

        // Đăng nhập / đăng ký / quên mật khẩu: chống dò mật khẩu & spam
        RateLimiter::for('auth', fn (Request $request) => [
            Limit::perMinute(10)->by($request->ip()),
            Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip()),
        ]);

        // Cập nhật vị trí realtime cần tần suất cao hơn
        RateLimiter::for('location', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));

        // Link đặt lại mật khẩu trỏ về trang Blade /reset-password/{token}
        ResetPassword::createUrlUsing(fn ($user, string $token) => route('password.reset', [
            'token' => $token,
            'email' => $user->email,
        ]));

        // Email đặt lại mật khẩu tiếng Việt (Mailable + template Blade riêng). Vẫn đi qua Notification ResetPassword
        // của Laravel nên Password::sendResetLink và Notification::fake hoạt động như cũ. Thời hạn đọc từ config.
        ResetPassword::toMailUsing(fn ($notifiable, string $token) => (new ResetPasswordMail(
            $notifiable,
            call_user_func(ResetPassword::$createUrlCallback, $notifiable, $token),
            (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire')
        ))->to($notifiable->getEmailForPasswordReset()));
    }
}
