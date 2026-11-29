<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LiveSession;
use App\Models\Post;
use App\Models\TeacherLocation;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Dữ liệu mẫu cho phát triển FE:  php artisan db:seed --class=DemoSeeder
 * Tài khoản: teacher@giasu.local / student@giasu.local – mật khẩu Password@123
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $teacherUser = User::firstOrCreate(['email' => 'teacher@giasu.local'], [
            'full_name' => 'Nguyễn Văn Thầy', 'phone' => '0900000001', 'birth_year' => 1990,
            'password_hash' => Hash::make('Password@123'), 'role' => 'teacher', 'status' => 'active',
        ]);

        $teacher = $teacherUser->teacherProfile()->firstOrCreate([], [
            'bio' => 'Giáo viên Toán – Lý với 8 năm kinh nghiệm luyện thi THPT Quốc gia.',
            'subjects' => 'Toán, Vật lý',
            'experience_years' => 8,
            'review_status' => 'approved',
        ]);

        $student = User::firstOrCreate(['email' => 'student@giasu.local'], [
            'full_name' => 'Trần Thị Học Sinh', 'phone' => '0900000002', 'birth_year' => 2007,
            'password_hash' => Hash::make('Password@123'), 'role' => 'student', 'status' => 'active',
        ]);

        if ($teacher->courses()->doesntExist()) {
            $n = 5;
            $course = Course::create([
                'teacher_id' => $teacher->id,
                'subject' => 'Luyện đề Toán 12',
                'description' => 'Ôn tập trọng tâm, luyện đề theo cấu trúc mới của Bộ GD&ĐT.',
                'num_live_sessions' => $n, 'max_students' => 12,
                'status' => 'published', 'approval_status' => 'approved',
            ]);

            foreach (range(0, $n - 1) as $i) {
                $course->sessions()->create([
                    'session_no' => $i + 1,
                    'title' => 'Buổi '.($i + 1),
                    'scheduled_at' => now()->addDays(7 * ($i + 1))->setTime(19, 30),
                    'status' => 'scheduled',
                ]);
            }

            $course->materials()->create([
                'type' => 'document', 'title' => 'Đề cương ôn tập (mẫu)',
                'file_url' => 'https://example.com/de-cuong.pdf', 'downloadable' => true,
            ]);
        }

        TeacherLocation::updateOrCreate(['teacher_id' => $teacher->id], [
            'lat' => 10.7769, 'lng' => 106.7009, 'is_online' => true, 'updated_at' => now(),
        ]);

        // Dữ liệu cho trang học sinh (khóa học, tài liệu, thời khóa biểu). Chỉ ở môi trường local, chạy lại không tạo trùng.
        if (app()->environment('local')) {
            $this->seedStudentDemo($teacher, $student);
        }

        Post::firstOrCreate(['author_id' => $student->id, 'content' => 'Chào mọi người! Mình vừa hoàn thành khóa Luyện đề Toán 12 và tiến bộ rất nhiều 🎉'],
            ['status' => 'approved']);
    }
    /**
     * Học sinh demo có: 1 khóa đang học (buổi đã hoàn tất có bản ghi, buổi hôm nay, buổi sắp tới, 3 tài liệu)
     * và 1 khóa chờ gia sư xác nhận (có 1 buổi trùng giờ với khóa đang học để thấy cảnh báo "Trùng lịch").
     */
    private function seedStudentDemo($teacher, User $student): void
    {
        $active = Course::firstOrCreate(
            ['teacher_id' => $teacher->id, 'subject' => 'Vật lý 12 – Dao động cơ'],
            [
                'description' => 'Hệ thống lại dao động điều hòa, con lắc lò xo, con lắc đơn và bài tập vận dụng.',
                'num_live_sessions' => 5, 'max_students' => 12, 'status' => 'published', 'approval_status' => 'approved',
            ]
        );

        if ($active->wasRecentlyCreated) {
            $slots = [
                ['status' => 'completed', 'at' => now()->subDays(7)->setTime(19, 30), 'minutes' => 125],
                ['status' => 'scheduled', 'at' => now()->addHours(2)->startOfHour(), 'minutes' => null],
                ['status' => 'scheduled', 'at' => now()->addDays(2)->setTime(19, 30), 'minutes' => null],
                ['status' => 'scheduled', 'at' => now()->addDays(9)->setTime(19, 30), 'minutes' => null],
                ['status' => 'scheduled', 'at' => now()->addDays(16)->setTime(19, 30), 'minutes' => null],
            ];
            foreach ($slots as $i => $slot) {
                $session = $active->sessions()->create([
                    'session_no' => $i + 1, 'title' => 'Buổi '.($i + 1),
                    'scheduled_at' => $slot['at'], 'duration_minutes' => $slot['minutes'], 'status' => $slot['status'],
                ]);
                if ($slot['status'] === 'completed') {
                    LiveSession::create([
                        'course_session_id' => $session->id, 'room_id' => 'demo-'.Str::lower(Str::random(10)),
                        'started_at' => $slot['at'], 'ended_at' => $slot['at']->copy()->addMinutes($slot['minutes']),
                        'recording_url' => 'https://example.com/ban-ghi-buoi-1.mp4',
                    ]);
                }
            }

            $active->materials()->create(['type' => 'document', 'title' => 'Đề cương Dao động cơ', 'file_url' => 'https://example.com/de-cuong-dao-dong.pdf', 'downloadable' => true]);
            $active->materials()->create(['type' => 'document', 'title' => 'Bài tập tự luyện – Con lắc lò xo', 'file_url' => 'https://example.com/bai-tap-con-lac.pdf', 'downloadable' => true]);
            $active->materials()->create(['type' => 'video', 'title' => 'Video bài giảng: Dao động điều hòa', 'file_url' => 'https://example.com/video-dao-dong', 'downloadable' => false]);
        }

        Enrollment::firstOrCreate(
            ['course_id' => $active->id, 'student_id' => $student->id],
            ['status' => 'active', 'confirmed_at' => now()->subDays(8)]
        );

        $pending = Course::firstOrCreate(
            ['teacher_id' => $teacher->id, 'subject' => 'Toán 12 – Hình học không gian'],
            [
                'description' => 'Quan hệ song song, vuông góc và thể tích khối đa diện.',
                'num_live_sessions' => 4, 'max_students' => 12, 'status' => 'published', 'approval_status' => 'approved',
            ]
        );

        if ($pending->wasRecentlyCreated) {
            foreach ([2, 4, 11, 18] as $i => $days) {
                $pending->sessions()->create([
                    'session_no' => $i + 1, 'title' => 'Buổi '.($i + 1),
                    // Buổi 1 trùng giờ với buổi 3 của khóa Vật lý (cùng ngày +2, 19:30) để demo cảnh báo trùng lịch.
                    'scheduled_at' => now()->addDays($days)->setTime(19, 30), 'status' => 'scheduled',
                ]);
            }
        }

        Enrollment::firstOrCreate(
            ['course_id' => $pending->id, 'student_id' => $student->id],
            ['status' => 'pending_confirmation']
        );
    }
}
