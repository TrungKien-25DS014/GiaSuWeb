<?php

namespace App\Http\Controllers;

use App\Models\SiteBanner;
use App\Services\PublicContentService;

class HomeController extends Controller
{
    public function __construct(
        protected PublicContentService $content,
    ) {}

    // GET /  — trang chủ dùng chung cho khách / học sinh / gia sư / admin (navbar tự đổi theo vai trò)
    public function index()
    {
        return view('home.index', [
            'roadmapBannerUrl' => SiteBanner::urlFor(SiteBanner::SLOT_HOME_ROADMAP),
            'stats' => [
                'active_teachers' => $this->content->publicTutorsCount(),
                'open_courses' => $this->content->openCoursesCount(),
                'completed_enrollments' => $this->content->completedPublicEnrollmentsCount(),
                'avg_rating' => $this->content->averagePublicTutorRating(),
            ],
            'tutors' => $this->content->homepageTutors(10),
            'courses' => $this->content->featuredCourses(5),
            'activities' => $this->content->latestActivities(15),
            'latestPost' => $this->content->latestApprovedPost(),
            'achievements' => $this->content->publicAchievements(3)->getCollection(),
        ]);
    }
}
