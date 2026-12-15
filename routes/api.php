<?php

use App\Http\Controllers\Api\AchievementController;
use App\Http\Controllers\Api\Admin\AchievementApprovalController;
use App\Http\Controllers\Api\Admin\ConfigController as AdminConfigController;
use App\Http\Controllers\Api\Admin\CourseApprovalController;
use App\Http\Controllers\Api\Admin\MonitorController;
use App\Http\Controllers\Api\Admin\PostApprovalController;
use App\Http\Controllers\Api\Admin\TeacherApprovalController;
use App\Http\Controllers\Api\Admin\TeacherManagementController;
use App\Http\Controllers\Api\Admin\UserController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CommunityController;
use App\Http\Controllers\Api\ConfigController;
use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\Api\CourseMaterialController;
use App\Http\Controllers\Api\CourseSessionController;
use App\Http\Controllers\Api\CourseSessionMaterialController;
use App\Http\Controllers\Api\EnrollmentController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\LiveKitWebhookController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PresenceController;
use App\Http\Controllers\Api\StudentScheduleController;
use App\Http\Controllers\Api\TeacherLocationController;
use App\Http\Controllers\Api\TeacherProfileController;
use App\Http\Controllers\Api\TeacherRatingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API routes  (tiền tố /api được thêm tự động ở bootstrap/app.php)
|--------------------------------------------------------------------------
| Phân quyền: auth:sanctum (Bearer token) + active (tài khoản còn hoạt động) + role:<vai trò>
*/

// Mọi tham số {id} đều là UUID: chặn sớm giá trị rác (vd "pending" không bị hiểu nhầm là id)
foreach (['course', 'enrollment', 'session', 'material', 'document', 'post', 'teacher',
    'teacherProfile', 'achievement', 'user', 'notification', 'attachment'] as $param) {
    Route::pattern($param, '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}');
}

Route::get('/health', HealthController::class);
Route::post('/livekit/webhook', LiveKitWebhookController::class);
Route::get('/config/public', [ConfigController::class, 'publicConfig']);

// ------------------------------------------------------------------ Auth (công khai)
Route::prefix('auth')->middleware('throttle:auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);
});

// ------------------------------------------------------------------ Công khai (không cần đăng nhập)
Route::get('/courses', [CourseController::class, 'index']);
Route::get('/courses/{course}', [CourseController::class, 'show']);
Route::get('/teachers/{teacherProfile}', [TeacherProfileController::class, 'publicShow']);
Route::get('/teachers/{teacherProfile}/reviews', [TeacherProfileController::class, 'publicReviews']);
Route::get('/teacher-locations', [TeacherLocationController::class, 'index']);
Route::get('/community/posts', [CommunityController::class, 'index']);
Route::get('/community/posts/{post}/comments', [CommunityController::class, 'comments']);
Route::get('/community/attachments/{attachment}', [CommunityController::class, 'attachment'])->name('community.attachments.file');
Route::get('/achievements/public', [AchievementController::class, 'publicIndex']);
Route::get('/achievements/students/{user}', [AchievementController::class, 'publicStudentShow']);

// Tải file có chữ ký URL (do server cấp, hết hạn sau 30 phút) – trình duyệt/thẻ <video> không gửi được Bearer token
Route::get('/materials/{material}/file', [CourseMaterialController::class, 'file'])->middleware('signed')->name('materials.file');
Route::get('/teacher-documents/{document}/file', [TeacherProfileController::class, 'documentFile'])->middleware('signed')->name('teacher-documents.file');

// ------------------------------------------------------------------ Đã đăng nhập
Route::middleware(['auth:sanctum', 'active', 'presence'])->group(function () {

    // Heartbeat "đang online" (public/js/presence.js gọi định kỳ); middleware presence ghi users.last_seen_at
    Route::get('/presence/ping', [PresenceController::class, 'ping']);

    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::patch('/auth/me', [AuthController::class, 'updateMe']);
    Route::post('/auth/change-password', [AuthController::class, 'changePassword']);

    // Chuông thông báo (mục 1.3) — dùng chung cho cả 3 role, tự lọc theo auth()->id()
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);

    // Cộng đồng (FR-9)
    Route::get('/community/my-posts', [CommunityController::class, 'mine']);
    Route::post('/community/posts', [CommunityController::class, 'store']);
    Route::put('/community/posts/{post}', [CommunityController::class, 'update']);
    Route::post('/community/posts/{post}/edit', [CommunityController::class, 'update']);
    Route::delete('/community/posts/{post}', [CommunityController::class, 'destroy']);
    Route::post('/community/posts/{post}/comments', [CommunityController::class, 'comment']);
    Route::post('/community/posts/{post}/like', [CommunityController::class, 'toggleLike']);
    Route::post('/community/posts/{post}/reaction', [CommunityController::class, 'react']);

    // Chi tiết ghi danh: học sinh chủ đơn / gia sư chủ khóa / admin
    Route::get('/enrollments/{enrollment}', [EnrollmentController::class, 'show']);

    // Tài liệu của từng buổi live (quyền được kiểm tra theo chủ khóa / học sinh đã xác nhận).
    Route::get('/course-sessions/{session}/materials', [CourseSessionMaterialController::class, 'index']);
    Route::get('/course-session-materials/{material}/download', [CourseSessionMaterialController::class, 'download'])
        ->name('course-session-materials.download');

    // ============================== STUDENT
    Route::middleware('role:student')->group(function () {
        // Đăng ký khóa học -> chờ gia sư xác nhận
        Route::post('/enrollments', [EnrollmentController::class, 'store']);
        Route::get('/my-courses', [EnrollmentController::class, 'myCourses']);
        Route::get('/my-schedule', [StudentScheduleController::class, 'index']);
        Route::get('/enrollments/{enrollment}/materials', [CourseMaterialController::class, 'indexForStudent']);
        Route::post('/course-sessions/{session}/join', [CourseSessionController::class, 'join']);
        Route::get('/course-sessions/{session}/recording', [CourseSessionController::class, 'recording']);

        Route::post('/teacher-ratings', [TeacherRatingController::class, 'store']);

        Route::get('/achievements', [AchievementController::class, 'index']);
        Route::post('/achievements', [AchievementController::class, 'store']);
    });

    // ============================== TEACHER
    Route::middleware('role:teacher')->prefix('teacher')->group(function () {
        // Hồ sơ và giấy tờ của gia sư đã được duyệt
        Route::get('/profile', [TeacherProfileController::class, 'show']);
        Route::put('/profile', [TeacherProfileController::class, 'update']);
        Route::patch('/profile-full', [TeacherProfileController::class, 'updateFull']);
        Route::get('/documents', [TeacherProfileController::class, 'documents']);
        Route::post('/documents', [TeacherProfileController::class, 'uploadDocument']);
        Route::delete('/documents/{document}', [TeacherProfileController::class, 'deleteDocument']);

        // Khóa học & học sinh & buổi học
        Route::get('/courses', [CourseController::class, 'mine']);
        Route::get('/enrollments', [EnrollmentController::class, 'teacherEnrollments']);
        Route::get('/sessions/upcoming', [CourseSessionController::class, 'upcoming']);
        Route::get('/sessions/calendar', [CourseSessionController::class, 'calendar']);
    });

    Route::middleware('role:teacher')->group(function () {
        Route::post('/courses', [CourseController::class, 'store']);
        Route::put('/courses/{course}', [CourseController::class, 'update']);
        Route::post('/courses/{course}/publish', [CourseController::class, 'publish']);
        Route::post('/courses/{course}/unpublish', [CourseController::class, 'unpublish']);
        Route::post('/courses/{course}/thumbnail', [CourseController::class, 'uploadThumbnail']);
        Route::post('/courses/{course}/sessions', [CourseSessionController::class, 'storeForCourse']);
        Route::get('/courses/{course}/materials', [CourseMaterialController::class, 'indexForTeacher']);
        Route::post('/courses/{course}/materials', [CourseMaterialController::class, 'store']);
        Route::delete('/courses/{course}/materials/{material}', [CourseMaterialController::class, 'destroy']);

        Route::get('/enrollments/pending', [EnrollmentController::class, 'pendingForTeacher']);
        Route::post('/enrollments/{enrollment}/confirm', [EnrollmentController::class, 'confirm']);
        Route::post('/enrollments/{enrollment}/reject', [EnrollmentController::class, 'reject']);

        Route::patch('/course-sessions/{session}', [CourseSessionController::class, 'update']);
        Route::post('/course-sessions/{session}/start-live', [CourseSessionController::class, 'startLive']);
        Route::post('/course-sessions/{session}/end-live', [CourseSessionController::class, 'endLive']);
        Route::post('/course-sessions/{session}/materials', [CourseSessionMaterialController::class, 'store']);
        Route::delete('/course-sessions/{session}/materials/{material}', [CourseSessionMaterialController::class, 'destroy']);

        Route::put('/teacher-locations', [TeacherLocationController::class, 'update'])->middleware('throttle:location');
    });

    // ============================== ADMIN
    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::get('/teacher-approvals', [TeacherApprovalController::class, 'index']);
        Route::post('/teacher-approvals/{teacher}/approve', [TeacherApprovalController::class, 'approve']);
        Route::post('/teacher-approvals/{teacher}/reject', [TeacherApprovalController::class, 'reject']);
        Route::post('/teacher-documents/{document}/approve', [TeacherApprovalController::class, 'approveDocument']);
        Route::post('/teacher-documents/{document}/reject', [TeacherApprovalController::class, 'rejectDocument']);

        Route::get('/posts', [PostApprovalController::class, 'index']);
        Route::post('/posts/{post}/approve', [PostApprovalController::class, 'approve']);
        Route::post('/posts/{post}/reject', [PostApprovalController::class, 'reject']);

        Route::get('/achievements', [AchievementApprovalController::class, 'index']);
        Route::get('/achievements/{achievement}/evidence-image', [AchievementApprovalController::class, 'evidenceImage']);
        Route::post('/achievements/{achievement}/approve', [AchievementApprovalController::class, 'approve']);
        Route::post('/achievements/{achievement}/reject', [AchievementApprovalController::class, 'reject']);

        Route::get('/config', [AdminConfigController::class, 'index']);
        Route::put('/config', [AdminConfigController::class, 'update']);

        // Khóa học: danh sách toàn bộ (10/trang), chi tiết, duyệt / từ chối
        Route::get('/courses', [CourseApprovalController::class, 'index']);
        Route::get('/courses/{course}', [CourseApprovalController::class, 'show']);
        Route::post('/courses/{course}/approve', [CourseApprovalController::class, 'approve']);
        Route::post('/courses/{course}/reject', [CourseApprovalController::class, 'reject']);

        Route::get('/monitor/summary', [MonitorController::class, 'summary']);
        Route::get('/monitor/abandoned-courses', [MonitorController::class, 'abandonedCourses']);
        Route::get('/monitor/abandoned-enrollments', [MonitorController::class, 'abandonedEnrollments']);

        // Quản lý người dùng
        Route::get('/users/stats', [UserController::class, 'stats']);
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::get('/users/{user}', [UserController::class, 'show']);
        Route::put('/users/{user}', [UserController::class, 'update']);
        Route::patch('/users/{user}/status', [UserController::class, 'updateStatus']);
        Route::delete('/users/{user}', [UserController::class, 'destroy']);

        // Quản lý gia sư
        Route::get('/teachers', [TeacherManagementController::class, 'index']);
        Route::post('/teachers', [TeacherManagementController::class, 'store']);
        Route::put('/teachers/{teacher}', [TeacherManagementController::class, 'update']);
        Route::delete('/teachers/{teacher}', [TeacherManagementController::class, 'destroy']);

        // Kích hoạt xử lý buổi học thủ công (scheduler vẫn là đường chính)
        Route::post('/course-sessions/{session}/complete', [CourseSessionController::class, 'complete']);
        Route::post('/course-sessions/{session}/mark-missed', [CourseSessionController::class, 'markMissed']);
    });
});
