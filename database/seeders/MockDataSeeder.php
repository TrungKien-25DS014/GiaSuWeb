<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\StudentAchievement;
use App\Models\TeacherLocation;
use App\Models\TeacherProfile;
use App\Models\TeacherRating;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Dữ liệu giả ~200 người dùng để chỉnh giao diện (đặc biệt trang Bảng thành tích):
 *   70 gia sư  (64 đã duyệt + 4 chờ duyệt + 2 bị từ chối)
 *   130 học sinh (đa số có thành tích đã duyệt, số lượng phân bố đều để có hạng 1..20 và có đồng hạng)
 *
 * Chạy:   php artisan db:seed --class=MockDataSeeder
 * Chạy lại được nhiều lần: mỗi lần sẽ XÓA sạch dữ liệu mock cũ (email đuôi @mock.giasu.local) rồi tạo lại.
 * Không đụng tới tài khoản thật / DemoSeeder / admin.
 *
 * Tài khoản đăng nhập:  gv001@mock.giasu.local ... gv070@mock.giasu.local   (gia sư)
 *                       hs001@mock.giasu.local ... hs130@mock.giasu.local   (học sinh)
 * Mật khẩu chung: Password@123
 *
 * Dữ liệu cố định theo seed (chạy lại ra đúng bộ giống nhau), đổi SEED nếu muốn bộ khác.
 */
class MockDataSeeder extends Seeder
{
    private const SEED = 20261127;
    private const DOMAIN = '@mock.giasu.local';
    private const PASSWORD = 'Password@123';
    private const TEACHERS = 70;
    private const STUDENTS = 130;
    /** Số gia sư đã duyệt (còn lại: 4 pending + 2 rejected). */
    private const APPROVED = 64;
    /** Bật/tắt ảnh đại diện từ pravatar.cc (khoảng 15% tài khoản vẫn để trống để thấy chữ cái đầu). */
    private const USE_AVATARS = true;

    private const HO = ['Nguyễn', 'Trần', 'Lê', 'Phạm', 'Hoàng', 'Huỳnh', 'Phan', 'Vũ', 'Võ', 'Đặng', 'Bùi', 'Đỗ', 'Hồ', 'Ngô', 'Dương', 'Lý', 'Đinh', 'Trương', 'Lâm', 'Mai'];
    private const DEM_NAM = ['Văn', 'Minh', 'Quốc', 'Hoàng', 'Đức', 'Gia', 'Anh', 'Thanh', 'Hữu', 'Ngọc', 'Tuấn', 'Công', 'Duy', 'Xuân', 'Bảo'];
    private const DEM_NU = ['Thị', 'Ngọc', 'Thu', 'Minh', 'Khánh', 'Bảo', 'Hồng', 'Phương', 'Thanh', 'Diễm', 'Kim', 'Mỹ', 'Tú', 'Hà', 'Như'];
    private const TEN_NAM = ['Long', 'Khoa', 'Hùng', 'Nam', 'Bảo', 'Phúc', 'Khang', 'Huy', 'Dũng', 'Tâm', 'Quân', 'Thịnh', 'Trung', 'Đạt', 'Việt', 'Kiên', 'Lâm', 'Sơn', 'Tín', 'Hiếu'];
    private const TEN_NU = ['Châu', 'Hà', 'Linh', 'Mai', 'Ngân', 'Oanh', 'Phương', 'Quyên', 'Thảo', 'Trang', 'Vy', 'Yến', 'An', 'Chi', 'Dung', 'Hạnh', 'Lan', 'My', 'Nhi', 'Uyên'];

    private const SUBJECTS = ['Toán', 'Vật lý', 'Hóa học', 'Sinh học', 'Ngữ văn', 'Tiếng Anh', 'Lịch sử', 'Địa lý', 'Tin học', 'Tiếng Nhật', 'Tiếng Hàn', 'Tiếng Pháp', 'IELTS', 'Luyện thi vào 10'];

    private const COURSE_TOPICS = [
        'Toán' => ['Luyện đề Toán 12', 'Hàm số và đạo hàm', 'Hình học không gian', 'Toán 9 ôn thi vào 10'],
        'Vật lý' => ['Dao động cơ', 'Điện xoay chiều', 'Vật lý 10 nền tảng'],
        'Hóa học' => ['Hóa hữu cơ 11', 'Ôn thi THPT môn Hóa', 'Hóa 9 cơ bản'],
        'Sinh học' => ['Di truyền học', 'Sinh 12 trọng tâm'],
        'Ngữ văn' => ['Nghị luận xã hội', 'Văn 12 ôn thi', 'Kỹ năng viết đoạn văn'],
        'Tiếng Anh' => ['Giao tiếp cơ bản', 'Ngữ pháp THPT', 'Tiếng Anh 9 lên 10'],
        'Lịch sử' => ['Lịch sử 12 hệ thống', 'Sơ đồ tư duy Lịch sử'],
        'Địa lý' => ['Địa lý 12 và Atlat', 'Địa lý 10 nền tảng'],
        'Tin học' => ['Lập trình Python cơ bản', 'Tin học 11 và thuật toán'],
        'Tiếng Nhật' => ['Tiếng Nhật N5', 'Tiếng Nhật N4'],
        'Tiếng Hàn' => ['Tiếng Hàn sơ cấp 1', 'Luyện thi TOPIK I'],
        'Tiếng Pháp' => ['Tiếng Pháp A1', 'Luyện phát âm tiếng Pháp'],
        'IELTS' => ['IELTS 5.5 cấp tốc', 'IELTS Writing Task 2', 'IELTS Speaking thực chiến'],
        'Luyện thi vào 10' => ['Luyện đề vào 10 Toán', 'Luyện đề vào 10 Văn', 'Tổng ôn vào 10'],
    ];

    private const RATING_COMMENTS = [
        'Cô dạy dễ hiểu, em tiến bộ rõ rệt.', 'Thầy nhiệt tình, chữa bài rất kỹ.', 'Buổi học vui, không bị áp lực.',
        'Giáo án rõ ràng, tài liệu đầy đủ.', 'Giải đáp thắc mắc nhanh, đúng trọng tâm.', 'Phù hợp để ôn thi cấp tốc.',
        'Cần thêm bài tập nâng cao hơn.', 'Dạy hay nhưng đôi lúc hơi nhanh.', null, null, null,
    ];

    private const ACHIEVEMENT_TEXT = [
        'Giải thưởng / cuộc thi' => ['Giải Nhì Olympic cấp thành phố', 'Giải Ba cuộc thi Khoa học kỹ thuật', 'Giải Khuyến khích Olympic 30/4', 'Giải Nhất cuộc thi Hùng biện tiếng Anh', 'Vào vòng chung kết cuộc thi Toán học trẻ'],
        'Chứng chỉ / bằng khen' => ['Chứng chỉ IELTS 7.0', 'Bằng khen học sinh giỏi cấp trường', 'Chứng chỉ MOS Excel', 'Chứng chỉ JLPT N4', 'Giấy khen học sinh tiêu biểu'],
        'Kết quả học tập / điểm số' => ['Điểm trung bình học kỳ 9.2', 'Đạt 9.5 điểm môn Toán kỳ thi giữa kỳ', 'Tăng 2 điểm sau 1 tháng học', 'Đứng hạng 1 của lớp'],
        'Dự án / sản phẩm học tập' => ['Dự án ứng dụng quản lý chi tiêu', 'Mô hình khoa học về năng lượng tái tạo', 'Podcast học tiếng Anh do em tự làm', 'Website giới thiệu di tích địa phương'],
        'Hoạt động cộng đồng' => ['Tình nguyện Mùa hè xanh', 'Tổ chức quyên góp sách cho trẻ em vùng cao', 'Gia sư miễn phí cho bạn nhỏ trong xóm'],
        'Khác' => ['Thành viên tích cực của CLB học thuật', 'Đạt danh hiệu Gương mặt trẻ tiêu biểu'],
    ];

    /** Số thành tích ĐÃ DUYỆT của từng học sinh, theo thứ tự giảm dần (phần còn lại = 0). Top 3 không đồng hạng, đồng hạng bắt đầu từ hạng 4. */
    private const ACHIEVEMENT_COUNTS = [
        9, 8, 7,
        6, 6, 5, 5, 5, 4, 4, 4, 4, 3, 3, 3, 3, 3, 3, 3, 3,
        2, 2, 2, 2, 2, 2, 2, 2, 2, 2, 2, 2,
        1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1,
    ];

    /** @var array<string,float> teacher_profiles.id => điểm trung bình mục tiêu */
    private array $targetByTeacher = [];

    public function run(): void
    {
        mt_srand(self::SEED);
        $hash = Hash::make(self::PASSWORD); // hash 1 lần dùng chung cho cả 200 tài khoản (nhanh hơn nhiều)

        DB::transaction(function () use ($hash) {
            User::where('email', 'like', '%'.self::DOMAIN)->delete(); // cascade: profile, course, enrollment, rating, achievement...

            $usedNames = [];
            $teachers = $this->makeTeachers($hash, $usedNames);
            $students = $this->makeStudents($hash, $usedNames);

            $approved = array_values(array_filter($teachers, fn ($t) => $t->review_status === 'approved'));
            $this->makeCoursesRatingsAndLocations($approved, $students);
            $this->makeAchievements($students, $approved);
        });

        $this->command?->info('Đã tạo '.self::TEACHERS.' gia sư + '.self::STUDENTS.' học sinh (mật khẩu: '.self::PASSWORD.').');
        $this->command?->info('Ví dụ: gv001'.self::DOMAIN.' / hs001'.self::DOMAIN);
    }

    // ------------------------------------------------------------------ Gia sư
    private function makeTeachers(string $hash, array &$usedNames): array
    {
        // Điểm trung bình mục tiêu, giảm dần. Top 3 phân biệt (5.0 / 4.9 / 4.8), từ hạng 4 trở đi tự nhiên có đồng hạng.
        $targets = [5.0, 4.9, 4.8];
        for ($i = 3; $i < self::APPROVED; $i++) {
            $targets[] = round(max(3.5, 4.75 - $i * 0.02 - $this->rand01() * 0.05), 1);
        }
        $order = range(0, self::APPROVED - 1);
        $this->shuffle($order); // gia sư nào ứng với điểm nào là ngẫu nhiên

        $statuses = array_merge(array_fill(0, self::APPROVED, 'approved'), ['pending', 'pending', 'pending', 'pending', 'rejected', 'rejected']);

        $teachers = [];
        for ($i = 1; $i <= self::TEACHERS; $i++) {
            $female = $this->rand01() < 0.55;
            $name = $this->uniqueName($female, $usedNames);
            $user = $this->makeUser($i, 'gv', $name, 'teacher', $hash, 1975 + mt_rand(0, 28));

            $subjects = $this->pick(self::SUBJECTS, mt_rand(1, 3));
            $years = mt_rand(1, 20);
            $status = $statuses[$i - 1];

            $teacher = TeacherProfile::create([
                'user_id' => $user->id,
                'bio' => 'Gia sư '.implode(', ', $subjects).' với '.$years.' năm kinh nghiệm, ưu tiên cách dạy dễ hiểu và bám sát mục tiêu của từng học sinh.',
                'experience' => $years.' năm giảng dạy; từng làm việc tại các trung tâm luyện thi và dạy kèm riêng cho học sinh THCS, THPT.',
                'subjects' => implode(', ', $subjects),
                'experience_years' => $years,
                'review_status' => $status,
                'review_note' => $status === 'rejected' ? 'Hồ sơ thiếu bằng cấp, vui lòng bổ sung.' : null,
                'rating_avg_month' => 5,
                'rating_total' => 5,
            ]);
            $teacher->setRelation('user', $user);
            $teachers[] = $teacher;
        }

        // Gắn điểm mục tiêu cho gia sư đã duyệt (lưu ở mảng riêng, KHÔNG gán vào model để khỏi bị lưu xuống DB)
        $k = 0;
        foreach ($teachers as $t) {
            if ($t->review_status === 'approved') {
                $this->targetByTeacher[$t->id] = $targets[$order[$k++]];
            }
        }

        return $teachers;
    }

    // ------------------------------------------------------------------ Học sinh
    private function makeStudents(string $hash, array &$usedNames): array
    {
        $students = [];
        for ($i = 1; $i <= self::STUDENTS; $i++) {
            $name = $this->uniqueName($this->rand01() < 0.5, $usedNames);
            $students[] = $this->makeUser($i, 'hs', $name, 'student', $hash, 2005 + mt_rand(0, 10));
        }

        return $students;
    }

    private function makeUser(int $n, string $prefix, string $name, string $role, string $hash, int $birthYear): User
    {
        $email = $prefix.str_pad((string) $n, 3, '0', STR_PAD_LEFT).self::DOMAIN;

        return User::create([
            'full_name' => $name,
            'birth_year' => $birthYear,
            'email' => $email,
            'phone' => '09'.str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT),
            'password_hash' => $hash,
            'avatar_url' => (self::USE_AVATARS && $this->rand01() > 0.15) ? 'https://i.pravatar.cc/128?u='.$email : null,
            'role' => $role,
            'status' => 'active',
            // ~20% đang online (hoạt động trong vài phút gần đây)
            'last_seen_at' => $this->rand01() < 0.2 ? now()->subSeconds(mt_rand(0, 120)) : now()->subHours(mt_rand(1, 400)),
        ]);
    }

    // ------------------------------------------------------------------ Khóa học + đánh giá + vị trí
    private function makeCoursesRatingsAndLocations(array $approvedTeachers, array $students): void
    {
        $monthKey = now()->format('Y-m');

        foreach ($approvedTeachers as $teacher) {
            $subjects = array_map('trim', explode(',', $teacher->subjects));

            // Số lượt đánh giá và các sao: dựng sao sao cho trung bình làm tròn 1 chữ số ≈ điểm mục tiêu
            $target = $this->targetByTeacher[$teacher->id];
            $isTop3 = $target >= 4.8;
            $n = $isTop3 ? 10 : mt_rand(5, 10);
            $deficit = (int) round((5 - $target) * $n);
            $stars = array_fill(0, $n, 5);
            for ($d = 0; $d < $deficit; $d++) {
                $idx = mt_rand(0, $n - 1);
                if ($stars[$idx] > 1) {
                    $stars[$idx]--;
                } else {
                    $d--; // chọn lại ô khác
                }
            }

            // Khóa học chính (có học viên đã hoàn thành → mới có đánh giá)
            $main = $this->makeCourse($teacher, $subjects, max($n, 12));
            $raters = $this->pick($students, $n);
            foreach ($raters as $j => $student) {
                $enrollment = Enrollment::create([
                    'course_id' => $main->id, 'student_id' => $student->id,
                    'status' => 'completed', 'confirmed_at' => now()->subDays(mt_rand(20, 60)),
                ]);
                TeacherRating::create([
                    'teacher_id' => $teacher->id, 'enrollment_id' => $enrollment->id,
                    'stars' => $stars[$j], 'comment' => self::RATING_COMMENTS[mt_rand(0, count(self::RATING_COMMENTS) - 1)],
                    'month_key' => $monthKey,
                ]);
            }

            $teacher->update([
                'rating_avg_month' => round(array_sum($stars) / $n, 1),
                'rating_total' => array_sum($stars),
            ]);

            // ~40% gia sư có thêm khóa thứ hai (đang mở, chưa ai học)
            if ($this->rand01() < 0.4) {
                $this->makeCourse($teacher, $subjects, 15);
            }

            // Vị trí quanh TP.HCM (cho bản đồ gia sư)
            TeacherLocation::updateOrCreate(['teacher_id' => $teacher->id], [
                'lat' => 10.70 + $this->rand01() * 0.16,
                'lng' => 106.62 + $this->rand01() * 0.16,
                'is_online' => $this->rand01() < 0.5,
                'updated_at' => now()->subMinutes(mt_rand(0, 3)),
            ]);
        }
    }

    private function makeCourse(TeacherProfile $teacher, array $subjects, int $max): Course
    {
        $subject = $subjects[array_rand($subjects)];
        $topics = self::COURSE_TOPICS[$subject] ?? [$subject.' cơ bản'];
        $title = $topics[mt_rand(0, count($topics) - 1)];

        return Course::create([
            'teacher_id' => $teacher->id,
            'subject' => $title,
            'description' => 'Khóa '.$title.' do gia sư '.$teacher->user->full_name.' giảng dạy, học qua livestream kèm tài liệu và bài tập tự luyện.',
            'num_live_sessions' => mt_rand(4, 12),
            'max_students' => $max,
            'status' => 'published',
            'approval_status' => 'approved',
        ]);
    }

    // ------------------------------------------------------------------ Thành tích học sinh
    private function makeAchievements(array $students, array $approvedTeachers): void
    {
        $pool = $students;
        $this->shuffle($pool);
        $types = array_keys(self::ACHIEVEMENT_TEXT);

        $make = function (User $s, string $status) use ($types, $approvedTeachers) {
            $type = $types[mt_rand(0, count($types) - 1)];
            $texts = self::ACHIEVEMENT_TEXT[$type];
            $reviewed = $status === 'pending' ? null : now()->subDays(mt_rand(0, 90))->subMinutes(mt_rand(0, 1440));

            StudentAchievement::create([
                'student_id' => $s->id,
                'teacher_id' => $this->rand01() < 0.7 ? $approvedTeachers[array_rand($approvedTeachers)]->id : null,
                'level' => $type,
                'description' => $texts[mt_rand(0, count($texts) - 1)],
                'evidence_url' => $this->rand01() < 0.5 ? 'https://example.com/minh-chung/'.mt_rand(1000, 9999) : null,
                'status' => $status,
                'reviewed_at' => $reviewed,
            ]);
        };

        // Thành tích đã duyệt theo bảng phân bố ở ACHIEVEMENT_COUNTS
        foreach (self::ACHIEVEMENT_COUNTS as $i => $count) {
            for ($c = 0; $c < $count; $c++) {
                $make($pool[$i], 'approved');
            }
        }

        // Một ít yêu cầu đang chờ duyệt / bị từ chối, rải trên các học sinh còn lại và vài học sinh đã có thành tích
        for ($i = 0; $i < 16; $i++) {
            $make($pool[mt_rand(0, count($pool) - 1)], 'pending');
        }
        for ($i = 0; $i < 8; $i++) {
            $make($pool[mt_rand(0, count($pool) - 1)], 'rejected');
        }
    }

    // ------------------------------------------------------------------ Tiện ích (dùng mt_rand để cố định theo SEED)
    private function rand01(): float
    {
        return mt_rand() / mt_getrandmax();
    }

    private function shuffle(array &$arr): void
    {
        for ($i = count($arr) - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            [$arr[$i], $arr[$j]] = [$arr[$j], $arr[$i]];
        }
    }

    private function pick(array $items, int $n): array
    {
        $copy = array_values($items);
        $this->shuffle($copy);

        return array_slice($copy, 0, $n);
    }

    private function uniqueName(bool $female, array &$used): string
    {
        for ($try = 0; $try < 50; $try++) {
            $ho = self::HO[mt_rand(0, count(self::HO) - 1)];
            $dem = $female ? self::DEM_NU[mt_rand(0, count(self::DEM_NU) - 1)] : self::DEM_NAM[mt_rand(0, count(self::DEM_NAM) - 1)];
            $ten = $female ? self::TEN_NU[mt_rand(0, count(self::TEN_NU) - 1)] : self::TEN_NAM[mt_rand(0, count(self::TEN_NAM) - 1)];
            $name = "$ho $dem $ten";
            if (! isset($used[$name])) {
                $used[$name] = true;

                return $name;
            }
        }

        return $name.' '.(count($used) + 1); // hiếm khi xảy ra: thêm số để không trùng
    }
}
