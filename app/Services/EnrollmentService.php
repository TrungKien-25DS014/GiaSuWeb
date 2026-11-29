<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Đăng ký khóa học: học sinh đăng ký -> chờ gia sư xác nhận (pending_confirmation) -> active | rejected.
 * Đơn chờ xác nhận mà khóa đã bắt đầu thì hệ thống tự từ chối (rejectStalePending).
 */
class EnrollmentService
{
    /**
     * FR-8: học sinh bấm "Đăng ký" -> tạo enrollment ở trạng thái chờ gia sư xác nhận.
     * Học sinh lấy từ người đang đăng nhập; khóa học bị khóa dòng để đếm chỗ tuần tự (chống vượt sĩ số).
     */
    public function enroll(User $student, Course $course): Enrollment
    {
        return DB::transaction(function () use ($student, $course) {
            $course = Course::whereKey($course->id)->lockForUpdate()->firstOrFail();

            $alreadyRegistered = Enrollment::where('course_id', $course->id)
                ->where('student_id', $student->id)
                ->whereIn('status', ['pending_confirmation', 'active', 'completed'])
                ->exists();
            abort_if($alreadyRegistered, 409, 'Bạn đã đăng ký khóa học này');

            abort_if(! $course->isOpenForEnrollment(), 409, 'Khóa học hiện không nhận đăng ký (đã đầy, đã bắt đầu hoặc chưa mở)');

            return Enrollment::create([
                'course_id' => $course->id,
                'student_id' => $student->id,
                'status' => 'pending_confirmation',
            ]);
        });
    }

    /** Bước 2a: gia sư XÁC NHẬN nhận học sinh -> active. */
    public function confirm(Enrollment $enrollment): Enrollment
    {
        return DB::transaction(function () use ($enrollment) {
            $enrollment = Enrollment::whereKey($enrollment->id)->lockForUpdate()->firstOrFail();

            abort_if($enrollment->status !== 'pending_confirmation', 409, 'Yêu cầu đã được xử lý trước đó');

            $course = $enrollment->course()->with('sessions')->firstOrFail();
            abort_if($course->hasStarted(), 409, 'Khóa học đã bắt đầu, không thể xác nhận thêm học sinh. Hãy từ chối yêu cầu này.');

            $enrollment->update(['status' => 'active', 'confirmed_at' => now()]);

            return $enrollment->fresh();
        });
    }

    /** Bước 2b: gia sư TỪ CHỐI (hoặc hệ thống tự từ chối do quá hạn xác nhận) -> rejected. */
    public function reject(Enrollment $enrollment): Enrollment
    {
        return DB::transaction(function () use ($enrollment) {
            $enrollment = Enrollment::whereKey($enrollment->id)->lockForUpdate()->firstOrFail();

            abort_if($enrollment->status !== 'pending_confirmation', 409, 'Yêu cầu đã được xử lý trước đó');

            $enrollment->update(['status' => 'rejected']);

            return $enrollment->fresh();
        });
    }

    /** Khóa đã bắt đầu mà gia sư chưa xác nhận -> tự từ chối đơn chờ xác nhận. */
    public function rejectStalePending(): int
    {
        $count = 0;

        // get() thay vì each(): each() phân trang theo offset, đổi status trong lúc lặp sẽ làm sót đơn.
        $pending = Enrollment::awaitingTeacher()->with('course.sessions')->get();

        foreach ($pending as $e) {
            if (! $e->course || ! $e->course->hasStarted()) {
                continue;
            }
            try {
                $this->reject($e);
                $count++;
            } catch (HttpException) {
                // 409: gia sư vừa xử lý đơn này -> bỏ qua.
            }
        }

        return $count;
    }
}
