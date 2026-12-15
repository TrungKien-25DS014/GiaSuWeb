<?php

use App\Http\Controllers\AchievementController;
use App\Http\Controllers\AdminBannerController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\Api\CourseSessionController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CommunityController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\TeacherController;
use App\Http\Controllers\TutorDirectoryController;
use Illuminate\Support\Facades\Route;

// ------------------------------------------------------------------ Công khai
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/community', [CommunityController::class, 'index'])->name('community');
Route::get('/achievements', [AchievementController::class, 'index'])->name('achievements');
Route::get('/terms', [LegalController::class, 'terms'])->name('legal.terms');
Route::get('/privacy', [LegalController::class, 'privacy'])->name('legal.privacy');
Route::get('/tutors', [TutorDirectoryController::class, 'index'])->name('tutors.index');

// ------------------------------------------------------------------ Khách (chưa đăng nhập)
Route::middleware(['guest', 'throttle:auth'])->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.store');
    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.update');
});

// ------------------------------------------------------------------ Đã đăng nhập (mọi vai trò)
Route::middleware(['auth', 'active', 'presence'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/community/my-posts', [CommunityController::class, 'mine'])->name('community.mine');
    Route::post('/community/posts', [CommunityController::class, 'store'])->name('community.store');
    Route::get('/community/posts/{post}/edit', [CommunityController::class, 'edit'])->name('community.posts.edit')->whereUuid('post');
    Route::patch('/community/posts/{post}', [CommunityController::class, 'update'])->name('community.posts.update')->whereUuid('post');
    Route::delete('/community/posts/{post}', [CommunityController::class, 'destroy'])->name('community.posts.destroy')->whereUuid('post');
    Route::post('/community/posts/{post}/comments', [CommunityController::class, 'comment'])->name('community.comment')->whereUuid('post');
    Route::post('/community/posts/{post}/like', [CommunityController::class, 'toggleLike'])->name('community.like')->whereUuid('post');
    Route::post('/community/posts/{post}/reaction', [CommunityController::class, 'react'])->name('community.reaction')->whereUuid('post');
});

Route::get('/community/attachments/{attachment}', [CommunityController::class, 'showAttachment'])
    ->name('community.attachments.show')->whereUuid('attachment');

// ------------------------------------------------------------------ Học sinh
Route::middleware(['auth', 'active', 'presence', 'role:student'])->group(function () {
    Route::get('/student', [StudentController::class, 'dashboard'])->name('student.dashboard');
    Route::post('/student/check-in', [StudentController::class, 'checkIn'])->name('student.check-in');
    Route::get('/student/courses', [StudentController::class, 'courses'])->name('student.courses');
    Route::get('/student/courses/{enrollment}', [StudentController::class, 'courseShow'])->name('student.courses.show')->whereUuid('enrollment');
    Route::get('/student/schedule', function () {
        return redirect()->route('student.courses', array_filter([
            'tab' => 'schedule',
            'week' => request()->query('week'),
        ]));
    })->name('student.schedule');

});

// ------------------------------------------------------------------ Gia sư
Route::middleware(['auth', 'active', 'presence', 'role:teacher'])->prefix('teacher')->group(function () {
    Route::get('/', [TeacherController::class, 'dashboard'])->name('teacher.dashboard');
    Route::get('/enrollments/pending', [TeacherController::class, 'pendingEnrollments'])->name('teacher.enrollments.pending');
    // Danh sách khóa dạy; các đơn chờ xác nhận có trang riêng và khối xử lý nhanh trên dashboard.
    // Tạo khóa học mới nằm trong modal "Đăng ký môn dạy", không có trang riêng.
    Route::get('/courses', [TeacherController::class, 'coursesIndex'])->name('teacher.courses.index');
    Route::get('/courses/{course}', [TeacherController::class, 'courseShow'])->name('teacher.courses.show')->whereUuid('course');
    Route::post('/courses/{course}/sessions', [CourseSessionController::class, 'storeForCourse'])
        ->name('teacher.courses.sessions.store')
        ->whereUuid('course');
    Route::get('/courses/{course}/sessions/{session}/live', [TeacherController::class, 'liveRoom'])
        ->name('teacher.courses.sessions.live')
        ->whereUuid('course')
        ->whereUuid('session');
});

// ------------------------------------------------------------------ Admin
Route::middleware(['auth', 'active', 'presence', 'role:admin'])->prefix('admin')->group(function () {
    Route::get('/', [AdminController::class, 'dashboard'])->name('admin.dashboard');
    Route::get('/users', [AdminController::class, 'users'])->name('admin.users');
    // Quản lý gia sư đã gộp vào Quản lý người dùng (bộ lọc vai trò = Gia sư). Giữ URL cũ để không gãy liên kết.
    Route::get('/teachers', [AdminController::class, 'teachers'])->name('admin.teachers');
    Route::get('/approvals', [AdminController::class, 'approvals'])->name('admin.approvals');
    Route::get('/monitor', [AdminController::class, 'monitor'])->name('admin.monitor');
    Route::get('/achievements', [AchievementController::class, 'index'])->name('admin.achievements');
    Route::get('/community', [CommunityController::class, 'index'])->name('admin.community');
    Route::get('/config', [AdminController::class, 'config'])->name('admin.config');

    // URL cũ của trang banner vẫn đưa về mục banner trong trang Cấu hình & Banner.
    Route::get('/banners', [AdminBannerController::class, 'index'])->name('admin.banners');
    // Các thao tác CRUD banner giữ route riêng; trang quản trị hiện dùng chung /admin/config.
    Route::post('/banners/{slot}', [AdminBannerController::class, 'update'])->name('admin.banners.update')->where('slot', '[a-z_]+');
    Route::delete('/banners/{slot}', [AdminBannerController::class, 'destroy'])->name('admin.banners.destroy')->where('slot', '[a-z_]+');

    // Slot nhiều banner (trang chủ): thêm / sửa / bật-tắt / đổi thứ tự / xóa
    Route::post('/banners/{slot}/items', [AdminBannerController::class, 'store'])->name('admin.banners.items.store')->where('slot', '[a-z_]+');
    Route::post('/banner-items/{banner}', [AdminBannerController::class, 'updateItem'])->name('admin.banners.items.update')->whereNumber('banner');
    Route::patch('/banner-items/{banner}/toggle', [AdminBannerController::class, 'toggle'])->name('admin.banners.items.toggle')->whereNumber('banner');
    Route::patch('/banner-items/{banner}/move', [AdminBannerController::class, 'move'])->name('admin.banners.items.move')->whereNumber('banner');
    Route::delete('/banner-items/{banner}', [AdminBannerController::class, 'destroyItem'])->name('admin.banners.items.destroy')->whereNumber('banner');
});
