<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| NFR-5: Scheduler – các job nền (buổi live, đăng ký, khóa tài khoản theo rating, thông báo)
|--------------------------------------------------------------------------
| Cần 1 dòng cron / Task Scheduler chạy MỖI PHÚT:   php artisan schedule:run
| (XAMPP/Windows: xem README, mục "Chạy scheduler").
|
| withoutOverlapping(N): khóa chống chạy chồng tự HẾT HẠN sau N phút. Nếu để mặc định (24 giờ) mà tiến trình bị kill
| (tắt máy, đóng cửa sổ XAMPP/Task Scheduler giữa chừng) thì job sẽ bị chặn suốt 24 giờ. onOneServer() cần cache store
| hỗ trợ khóa nguyên tử (database/file/redis...; KHÔNG dùng được với CACHE_STORE=null).
*/

// Quét buổi bỏ lỡ + đóng phiên live bị bỏ quên
Schedule::command('schedule:detect-missed-sessions')->everyTenMinutes()->withoutOverlapping(15)->onOneServer();

// Tự từ chối đơn đăng ký chờ gia sư xác nhận mà khóa học đã bắt đầu
Schedule::command('schedule:expire-stale-enrollments')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();

// Mở khóa gia sư hết hạn khóa
Schedule::command('schedule:lift-suspensions')->hourly()->withoutOverlapping(60)->onOneServer();

// Tính rating trung bình tháng & khóa tài khoản – 00:05 ngày đầu mỗi tháng
Schedule::command('schedule:calc-monthly-suspensions')->monthlyOn(1, '00:05')->withoutOverlapping(120)->onOneServer();

// Dọn personal access token (Sanctum) đã hết hạn
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Chuông thông báo (mục 1.3): nhắc gia sư + học sinh trước giờ 1 buổi live sắp diễn ra
Schedule::command('schedule:notify-upcoming-live')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();

// Thử lại xóa recording S3 của khóa đã đóng (BUG-08): lần xóa trước lỗi thì recording_url được giữ lại để lượt này xử lý tiếp.
Schedule::command('schedule:purge-recordings')->hourly()->withoutOverlapping(60)->onOneServer();