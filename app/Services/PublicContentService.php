<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Post;
use App\Models\StudentAchievement;
use App\Models\TeacherProfile;
use App\Models\TeacherRating;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Truy vấn dữ liệu công khai dùng để render Blade (trang chủ, cộng đồng, thành tích).
 * Controller gọi service này, Blade chỉ hiển thị – không có query nào nằm trong view.
 */
class PublicContentService
{
    /** Số bình luận tối đa nạp kèm mỗi bài ở trang /community. */
    public const COMMENTS_PER_POST = 50;

    // ------------------------------------------------------------------ Danh sách gia sư công khai (grid card)

    /** Gia sư đủ điều kiện hiển thị công khai: hồ sơ đã duyệt + tài khoản đang active (bị khóa/cấm thì tự ẩn). */
    public function publicTutorsQuery(): Builder
    {
        return TeacherProfile::query()
            ->where('review_status', 'approved')
            ->whereHas('user', fn ($u) => $u->where('status', 'active'));
    }

    /** Dữ liệu tối thiểu để vẽ card (chỉ số đếm lấy bằng subquery, không N+1). */
    private function withCardData(Builder $query): Builder
    {
        return $query
            ->with(['user:id,full_name,avatar_url', 'location'])
            ->withCount([
                'ratings',
                'courses as published_courses_count' => fn ($c) => $c->where('status', 'published'),
            ]);
    }

    /** @param Collection<int,TeacherProfile>|\Illuminate\Support\Collection $tutors */
    private function markOnline($tutors)
    {
        return $tutors->each(fn (TeacherProfile $t) => $t->setAttribute('is_online_now', $t->isOnlineNow()));
    }

    /**
     * N gia sư ngẫu nhiên cho trang chủ. Random + LIMIT ngay trong SQL (không kéo cả danh sách về PHP);
     * chỉ có ít hơn N gia sư đủ điều kiện thì trả đúng số thực tế.
     */
    public function randomTutors(int $limit = 10): Collection
    {
        return $this->markOnline(
            $this->withCardData($this->publicTutorsQuery())->inRandomOrder()->limit($limit)->get()
        );
    }

    /**
     * Gia sư cho trang chủ: xếp gia sư nổi bật trước, sau đó bổ sung ngẫu nhiên và không lặp hồ sơ.
     */
    public function homepageTutors(int $limit = 10, int $featuredLimit = 4): Collection
    {
        if ($limit < 1) {
            return new Collection;
        }

        $featuredIds = $featuredLimit > 0
            ? $this->featuredTutors($featuredLimit)->pluck('teacher_id')->all()
            : [];
        $featuredById = $featuredIds === []
            ? new Collection
            : $this->withCardData($this->publicTutorsQuery()->whereIn('id', $featuredIds))->get()->keyBy('id');

        $featured = new Collection(collect($featuredIds)
            ->map(function ($id) use ($featuredById) {
                $teacher = $featuredById->get($id);
                $teacher?->setAttribute('is_featured', true);

                return $teacher;
            })
            ->filter()
            ->values()
            ->all());

        $remaining = $limit - $featured->count();
        $random = new Collection;
        if ($remaining > 0) {
            $query = $this->publicTutorsQuery();
            if ($featuredIds !== []) {
                $query->whereNotIn('id', $featuredIds);
            }

            $random = $this->withCardData($query)->inRandomOrder()->limit($remaining)->get();
        }

        return $this->markOnline($featured->concat($random)->take($limit)->values());
    }

    /**
     * Danh sách đầy đủ có tìm kiếm / lọc / phân trang phía server.
     *
     * @param  array{q?:string,subject?:string,min_rating?:float|null,min_experience?:int|null,sort?:string}  $filters
     */
    public function tutorDirectory(array $filters, int $perPage = 30): LengthAwarePaginator
    {
        $like = fn (string $v) => '%'.addcslashes($v, '%_\\').'%';
        $q = trim((string) ($filters['q'] ?? ''));
        $subject = trim((string) ($filters['subject'] ?? ''));
        $minRating = $filters['min_rating'] ?? null;
        $minExp = $filters['min_experience'] ?? null;
        $sort = $filters['sort'] ?? 'rating';

        // Khớp theo "môn dạy" ghi trên hồ sơ HOẶC môn của khóa học đang mở của gia sư đó.
        $matchSubject = fn (Builder $query, string $term) => $query->where(fn ($w) => $w
            ->where('subjects', 'like', $like($term))
            ->orWhereHas('courses', fn ($c) => $c->where('status', 'published')->where('subject', 'like', $like($term))));

        $query = $this->withCardData($this->publicTutorsQuery())
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w
                ->whereHas('user', fn ($u) => $u->where('full_name', 'like', $like($q)))
                ->orWhere(fn ($s) => $matchSubject($s, $q))))
            ->when($subject !== '', fn ($b) => $matchSubject($b, $subject))
            // rating_avg_month mặc định 5 kể cả khi chưa có đánh giá -> chỉ tính khi thực sự có lượt đánh giá
            ->when($minRating, fn ($b) => $b->whereHas('ratings')->where('rating_avg_month', '>=', $minRating))
            ->when($minExp, fn ($b) => $b->where('experience_years', '>=', $minExp));

        match ($sort) {
            'newest' => $query->orderByDesc('teacher_profiles.created_at'),
            'experience' => $query->orderByDesc('experience_years')->orderByDesc('rating_avg_month'),
            default => $query
                ->orderByRaw('exists (select 1 from teacher_ratings tr where tr.teacher_id = teacher_profiles.id) desc')
                ->orderByDesc('rating_avg_month')
                ->orderByDesc('experience_years'),
        };

        // id làm khóa phụ để thứ tự ổn định giữa các trang (không trùng/sót gia sư khi chuyển trang)
        $page = $query->orderBy('teacher_profiles.id')->paginate($perPage)->withQueryString();
        $this->markOnline($page->getCollection());

        return $page;
    }

    /** Khóa học published của gia sư đã duyệt + đang hoạt động. */
    public function publishedCoursesQuery()
    {
        return Course::query()
            ->with(['teacher.user'])
            ->withCount(['enrollments as seats_taken' => fn ($q) => $q->whereIn('status', Enrollment::SEAT_STATUSES)])
            ->where('courses.status', 'published')
            ->whereHas('teacher', fn ($q) => $q->where('review_status', 'approved')
                ->whereHas('user', fn ($u) => $u->where('status', 'active')));
    }

    /** Khóa học nổi bật: sắp theo điểm sao trung bình tháng của gia sư. */
    public function featuredCourses(int $limit = 3): Collection
    {
        return $this->publishedCoursesQuery()
            ->orderByDesc(DB::table('teacher_profiles')->select('rating_avg_month')->whereColumn('teacher_profiles.id', 'courses.teacher_id'))
            ->latest()
            ->limit($limit)
            ->get();
    }

    /**
     * Khóa học gợi ý cho học sinh: khóa published (cùng quy tắc công khai với publishedCoursesQuery) trừ các khóa
     * học sinh đã đăng ký còn hiệu lực. Sắp xếp giống featuredCourses (điểm sao TB tháng của gia sư, rồi khóa mới nhất).
     *
     * @param  array<int,string>  $excludeCourseIds
     */
    public function suggestedCourses(array $excludeCourseIds, int $limit = 24): Collection
    {
        return $this->publishedCoursesQuery()
            ->when($excludeCourseIds !== [], fn ($q) => $q->whereNotIn('courses.id', $excludeCourseIds))
            ->orderByDesc(DB::table('teacher_profiles')->select('rating_avg_month')->whereColumn('teacher_profiles.id', 'courses.teacher_id'))
            ->latest('courses.created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * Gia sư nổi bật trang chủ: cùng tiêu chí với featuredCourses (điểm sao TB tháng của gia sư, rồi khóa mới nhất)
     * nhưng mỗi gia sư chỉ xuất hiện 1 lần (khóa học mới nhất của họ) — trước đây 1 gia sư nhiều khóa có thể chiếm cả 3 ô.
     */
    public function featuredTutors(int $limit = 4): Collection
    {
        $courses = $this->publishedCoursesQuery()
            ->orderByDesc(DB::table('teacher_profiles')->select('rating_avg_month')->whereColumn('teacher_profiles.id', 'courses.teacher_id'))
            ->latest()
            ->limit(max(50, $limit * 10))
            ->get();

        return $courses->unique('teacher_id')->take($limit)->values();
    }

    /**
     * "Bảng tin hôm nay": hoạt động công khai mới nhất = gia sư mới tham gia + khóa học mới tạo.
     * Chỉ lấy hồ sơ ĐÃ DUYỆT + tài khoản active, khóa học published của gia sư đã duyệt (cùng quy tắc công khai
     * với phần còn lại của site). Không có email/SĐT. Trả về collection mảng đơn giản, đã sắp theo thời gian giảm dần.
     *
     * @return \Illuminate\Support\Collection<int, array{type:string, teacher_id:?string, title:string, detail:?string, at:\Carbon\CarbonInterface}>
     */
    public function latestActivities(int $limit = 15): \Illuminate\Support\Collection
    {
        $teachers = TeacherProfile::with('user:id,full_name,avatar_url,status')
            ->where('review_status', 'approved')
            ->whereHas('user', fn ($u) => $u->where('status', 'active'))
            ->latest()
            ->limit($limit)
            ->get()
            ->map(fn (TeacherProfile $t) => [
                'type' => 'teacher',
                'teacher_id' => $t->id,
                'title' => $t->user?->full_name ?: 'Gia sư',
                'detail' => $t->subjects ?: null,
                'at' => $t->created_at,
            ]);

        $courses = $this->publishedCoursesQuery()
            ->latest('courses.created_at')
            ->limit($limit)
            ->get()
            ->map(fn (Course $c) => [
                'type' => 'course',
                'teacher_id' => $c->teacher_id,
                'title' => $c->subject,
                'detail' => trim(($c->teacher?->user?->full_name ?: 'Gia sư').' · '.$c->num_live_sessions.' buổi livestream'),
                'at' => $c->created_at,
            ]);

        return $teachers->concat($courses)->sortByDesc('at')->take($limit)->values();
    }

    public function openCoursesCount(): int
    {
        return $this->publishedCoursesQuery()->count();
    }

    /** Hồ sơ gia sư được duyệt và tài khoản còn hoạt động. */
    public function publicTutorsCount(): int
    {
        return $this->publicTutorsQuery()->count();
    }

    /** Lượt đăng ký hoàn tất khóa học của gia sư công khai, đang hoạt động. */
    public function completedPublicEnrollmentsCount(): int
    {
        return Enrollment::query()
            ->where('status', 'completed')
            ->whereHas('course.teacher', fn ($teacher) => $teacher
                ->where('review_status', 'approved')
                ->whereHas('user', fn ($user) => $user->where('status', 'active')))
            ->count();
    }

    /** Điểm trung bình từ đánh giá của học viên dành cho gia sư công khai. */
    public function averagePublicTutorRating(): ?float
    {
        $average = TeacherRating::query()
            ->whereHas('teacher', fn ($teacher) => $teacher
                ->where('review_status', 'approved')
                ->whereHas('user', fn ($user) => $user->where('status', 'active')))
            ->avg('stars');

        return $average === null ? null : round((float) $average, 1);
    }

    /** Bài đăng cộng đồng đã được Admin duyệt. */
    /**
     * @param  array{q?:?string, role?:?string, sort?:?string}  $filters
     *   q: tìm trong nội dung bài/tên tác giả · role: student|teacher (vai trò tác giả) · sort: latest|likes|comments
     */
    public function approvedPosts(int $perPage = 10, ?User $viewer = null, array $filters = []): LengthAwarePaginator
    {
        $q = trim((string) ($filters['q'] ?? ''));
        $role = in_array($filters['role'] ?? null, ['student', 'teacher'], true) ? $filters['role'] : null;
        $sort = in_array($filters['sort'] ?? null, ['likes', 'comments'], true) ? $filters['sort'] : 'latest';
        $like = '%'.addcslashes($q, '%_\\').'%';

        // Chỉ nạp tối đa COMMENTS_PER_POST bình luận MỚI NHẤT của mỗi bài (trước đây nạp TOÀN BỘ -> chậm/tốn RAM khi bài nhiều bình luận).
        // Tổng số vẫn có ở comments_count; xem đủ qua GET /api/community/posts/{post}/comments (đã phân trang).
        $posts = Post::with(['author:id,full_name,avatar_url,role', 'comments' => fn ($c) => $c->with('author:id,full_name,avatar_url,role')->latest()->limit(self::COMMENTS_PER_POST)])
            ->withCount(['comments', 'likes'])
            ->when($viewer, fn ($query) => $query->withExists(['likes as liked_by_me' => fn ($l) => $l->where('users.id', $viewer->id)]))
            ->where('status', 'approved')
            ->when($role, fn ($query) => $query->whereHas('author', fn ($a) => $a->where('role', $role)))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('content', 'like', $like)
                ->orWhereHas('author', fn ($a) => $a->where('full_name', 'like', $like))))
            ->when($sort === 'likes', fn ($query) => $query->orderByDesc('likes_count'))
            ->when($sort === 'comments', fn ($query) => $query->orderByDesc('comments_count'))
            ->latest()
            ->paginate($perPage)
            ->withQueryString();

        // View hiển thị bình luận theo thứ tự thời gian tăng dần như trước.
        $posts->getCollection()->each(fn (Post $p) => $p->setRelation('comments', $p->comments->reverse()->values()));

        return $posts;
    }

    public function latestApprovedPost(): ?Post
    {
        return Post::with('author:id,full_name,avatar_url,role')
            ->withCount(['comments', 'likes'])
            ->where('status', 'approved')->latest()->first();
    }

    /** Bảng vinh danh học sinh (chỉ thành tích đã duyệt). */
    public function publicAchievements(int $perPage = 10): LengthAwarePaginator
    {
        return StudentAchievement::with(['student:id,full_name,avatar_url', 'teacher.user'])
            ->where('status', 'approved')->latest('reviewed_at')->paginate($perPage);
    }

    /** Bảng xếp hạng gia sư theo điểm sao trung bình tháng. */
    public function teacherRanking(int $limit = 20): Collection
    {
        return TeacherProfile::with('user:id,full_name,avatar_url,status')
            ->where('review_status', 'approved')
            ->whereHas('user', fn ($u) => $u->where('status', 'active'))
            ->orderByDesc('rating_avg_month')
            ->limit($limit)
            ->get();
    }

    /**
     * Bảng xếp hạng học sinh theo số lượng thành tích đã duyệt (GROUP BY student_id), giảm dần.
     * Tie-break: người có thành tích được duyệt gần đây nhất (MAX(reviewed_at)) xếp trên.
     *
     * Lấy dư top $limit ở tầng DB (không LIMIT 3 cho podium ở đây) — luật "mở rộng podium khi
     * tie ở ranh giới hạng 3" được Controller tính lại bằng PHP sau khi đã có danh sách này.
     */
    public function studentAchievementRanking(int $limit = 20): Collection
    {
        return User::query()
            ->whereHas('achievements', fn ($q) => $q->where('status', 'approved'))
            ->withCount(['achievements as achievements_count' => fn ($q) => $q->where('status', 'approved')])
            ->withMax(['achievements as last_reviewed_at' => fn ($q) => $q->where('status', 'approved')], 'reviewed_at')
            ->orderByDesc('achievements_count')
            ->orderByDesc('last_reviewed_at')
            ->limit($limit)
            ->get();
    }
}