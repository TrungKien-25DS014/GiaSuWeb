<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\User;

/**
 * Service dùng chung để tạo thông báo cho cả 3 role (student/teacher/admin) — mục 1.3 đặc tả.
 * Gọi từ đúng những chỗ trigger được liệt kê trong đặc tả (TeacherApprovalController, EnrollmentController,
 * CourseSessionController, AchievementApprovalController, các scheduled job...),
 * tránh viết lặp code Notification::create() rải rác nhiều nơi.
 */
class NotificationService
{
    /**
     * @param  string  $type  vd 'teacher.profile_rejected', 'student.enrollment_confirmed'...
     */
    public function notify(User $user, string $type, string $title, ?string $body = null, ?string $linkUrl = null): Notification
    {
        return Notification::create([
            'user_id' => $user->id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'link_url' => $linkUrl,
        ]);
    }

    /** Gửi cùng 1 thông báo cho nhiều user cùng lúc (vd toàn bộ admin). */
    public function notifyMany(iterable $users, string $type, string $title, ?string $body = null, ?string $linkUrl = null): void
    {
        foreach ($users as $user) {
            $this->notify($user, $type, $title, $body, $linkUrl);
        }
    }

    /** Gửi cho toàn bộ admin đang active — dùng cho các sự kiện "Admin cần biết" (mục 1.3, nhóm admin). */
    public function notifyAdmins(string $type, string $title, ?string $body = null, ?string $linkUrl = null): void
    {
        $admins = User::where('role', 'admin')->where('status', 'active')->get();
        $this->notifyMany($admins, $type, $title, $body, $linkUrl);
    }
}
