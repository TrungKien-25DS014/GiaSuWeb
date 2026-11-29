<?php

namespace App\Http\Controllers;

use App\Models\SiteBanner;
use App\Services\PublicContentService;
use App\Services\TeacherMapService;

class HomeController extends Controller
{
    public function __construct(
        protected PublicContentService $content,
        protected TeacherMapService $map,
    ) {}

    // GET /  — trang chủ dùng chung cho khách / học sinh / gia sư / admin (navbar tự đổi theo vai trò)
    public function index()
    {
        // Bản đồ nhận cả gia sư ngoại tuyến (marker đỏ); mọi con số/danh sách "online" bên dưới chỉ tính is_online_now.
        $teacherLocations = $this->map->locations(['include_offline' => true]);
        $onlineLocations = $teacherLocations->where('is_online_now', true)->values();

        $ratings = $onlineLocations->map(fn ($l) => $l->teacher?->rating_avg_month)->filter(fn ($r) => $r > 0);

        return view('home.index', [
            // Banner trang chủ do Admin quản lý: chỉ banner đang bật + còn file ảnh, đúng thứ tự. Rỗng -> view bỏ qua khối banner.
            'homeBanners' => SiteBanner::activeForSlot(SiteBanner::SLOT_HOME),
            'roadmapBannerUrl' => SiteBanner::urlFor(SiteBanner::SLOT_HOME_ROADMAP),
            'teacherLocations' => $teacherLocations,
            'onlineTeacherIds' => $onlineLocations->pluck('teacher_id')->all(),
            'liveTeacherIds' => $teacherLocations->where('is_live', true)->pluck('teacher_id')->all(),
            'stats' => [
                'online_teachers' => $onlineLocations->count(),
                'open_courses' => $this->content->openCoursesCount(),
                'avg_rating' => $ratings->isNotEmpty() ? round($ratings->avg(), 1) : null,
            ],
            // Lưới gia sư thay cho bản đồ lớn: đúng 10 gia sư ngẫu nhiên đủ điều kiện công khai (random ngay trong SQL)
            'tutors' => $this->content->randomTutors(10),
            'featuredCourses' => $this->content->featuredTutors(4),
            'activities' => $this->content->latestActivities(15),
            'latestPost' => $this->content->latestApprovedPost(),
            'achievements' => $this->content->publicAchievements(3)->getCollection(),
        ]);
    }
}
