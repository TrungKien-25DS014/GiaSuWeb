<?php

namespace App\Services;

use App\Mail\CourseRejectedMail;
use App\Mail\TeacherApprovedMail;
use App\Mail\TeacherRejectedMail;
use App\Models\Course;
use App\Models\TeacherProfile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Gửi email khi hồ sơ gia sư chuyển sang "approved". Gửi ĐỒNG BỘ nhưng bọc try/catch: lỗi mail chỉ ghi log,
 * không bao giờ làm hỏng việc duyệt. Nơi gọi chịu trách nhiệm chỉ gọi khi trạng thái THỰC SỰ đổi sang approved (không gửi lặp).
 * sendRejected(): cùng mẫu cho trường hợp hồ sơ bị từ chối (kèm lý do Admin nhập). Cùng quy tắc: chỉ gọi khi trạng thái THỰC SỰ đổi sang rejected.
 */
class TeacherApprovalMailer
{
    public function sendApproved(TeacherProfile $teacher): bool
    {
        try {
            $user = $teacher->user;
            Mail::to($user->email)->send(new TeacherApprovedMail($user));

            return true;
        } catch (Throwable $e) {
            // Không log nội dung exception (có thể chứa thông tin SMTP); chỉ id + loại lỗi.
            Log::error('Gửi mail duyệt gia sư thất bại: '.get_class($e), ['teacher_profile_id' => $teacher->id]);

            return false;
        }
    }

    /** Email báo hồ sơ gia sư bị từ chối kèm lý do. Lỗi mail chỉ ghi log (id + loại lỗi), không làm hỏng việc từ chối. */
    public function sendRejected(TeacherProfile $teacher, string $reason): bool
    {
        try {
            $user = $teacher->user;
            Mail::to($user->email)->send(new TeacherRejectedMail($user, $reason));

            return true;
        } catch (Throwable $e) {
            Log::error('Gửi mail từ chối hồ sơ gia sư thất bại: '.get_class($e), ['teacher_profile_id' => $teacher->id]);

            return false;
        }
    }

    /** Email báo khóa học bị từ chối (cùng cách an toàn: lỗi mail chỉ ghi log, không làm hỏng việc từ chối). */
    public function sendCourseRejected(Course $course, string $reason): bool
    {
        try {
            $user = $course->teacher->user;
            Mail::to($user->email)->send(new CourseRejectedMail($user, $course, $reason));

            return true;
        } catch (Throwable $e) {
            Log::error('Gửi mail từ chối khóa học thất bại: '.get_class($e), ['course_id' => $course->id]);

            return false;
        }
    }
}
