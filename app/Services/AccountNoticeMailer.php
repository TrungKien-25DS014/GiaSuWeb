<?php

namespace App\Services;

use App\Mail\UserSuspendedMail;
use App\Mail\UserUnsuspendedMail;
use App\Models\User;
use App\Models\UserSuspension;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Email về khóa / mở khóa tài khoản. Cùng mẫu với TeacherApprovalMailer: gửi ĐỒNG BỘ nhưng bọc try/catch, lỗi mail chỉ ghi log
 * (id + loại lỗi, không ghi nội dung exception) và không bao giờ làm hỏng hay hoàn tác việc khóa / mở khóa.
 * Nơi gọi chỉ gọi khi trạng thái THỰC SỰ đổi => mỗi lần khóa / mở khóa gửi đúng một email.
 */
class AccountNoticeMailer
{
    public function sendSuspended(User $user, UserSuspension $suspension): bool
    {
        try {
            Mail::to($user->email)->send(new UserSuspendedMail($user, $suspension));

            return true;
        } catch (Throwable $e) {
            Log::error('Gửi mail khóa tài khoản thất bại: '.get_class($e), ['user_id' => $user->id]);

            return false;
        }
    }

    public function sendLifted(User $user, bool $automatic = false): bool
    {
        try {
            Mail::to($user->email)->send(new UserUnsuspendedMail($user, $automatic));

            return true;
        } catch (Throwable $e) {
            Log::error('Gửi mail mở khóa tài khoản thất bại: '.get_class($e), ['user_id' => $user->id]);

            return false;
        }
    }
}
