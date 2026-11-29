<?php

namespace App\Http\Controllers;

use App\Models\SiteBanner;
use App\Services\PublicContentService;
use Illuminate\Http\Request;

/** GET /tutors — danh sách gia sư công khai (khách + học sinh): tìm kiếm, lọc, phân trang 30/trang phía server. */
class TutorDirectoryController extends Controller
{
    public const PER_PAGE = 30;

    public const RATING_OPTIONS = ['4.5' => 'Từ 4.5 sao', '4' => 'Từ 4 sao', '3' => 'Từ 3 sao'];

    public const EXPERIENCE_OPTIONS = ['1' => 'Từ 1 năm', '3' => 'Từ 3 năm', '5' => 'Từ 5 năm'];

    public const SORT_OPTIONS = ['rating' => 'Đánh giá cao nhất', 'experience' => 'Nhiều kinh nghiệm nhất', 'newest' => 'Mới tham gia'];

    public function index(Request $request, PublicContentService $content)
    {
        // Giá trị lạ trên URL bị bỏ qua (không trả lỗi 422 cho một trang GET).
        // Chỉ nhận chuỗi: ?q[]=x (mảng) hoặc giá trị lạ đều bị bỏ qua thay vì gây lỗi 500.
        $str = fn (string $key) => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $q = mb_substr($str('q'), 0, 80);
        $subject = mb_substr($str('subject'), 0, 60);
        $rating = array_key_exists($str('rating'), self::RATING_OPTIONS) ? (float) $str('rating') : null;
        $exp = array_key_exists($str('exp'), self::EXPERIENCE_OPTIONS) ? (int) $str('exp') : null;
        $sort = array_key_exists($str('sort'), self::SORT_OPTIONS) ? $str('sort') : 'rating';

        $tutors = $content->tutorDirectory([
            'q' => $q, 'subject' => $subject, 'min_rating' => $rating, 'min_experience' => $exp, 'sort' => $sort,
        ], self::PER_PAGE);

        // Số trang vượt quá trang cuối (vd bộ lọc thu hẹp kết quả) -> về trang cuối thay vì hiện trang trống.
        if ($tutors->isEmpty() && $tutors->total() > 0) {
            return redirect()->to($tutors->url($tutors->lastPage()));
        }

        $role = $request->user()?->role;

        return view('tutors.index', [
            'tutors' => $tutors,
            'bannerUrl' => SiteBanner::urlFor(SiteBanner::SLOT_TUTOR_LIST),
            'filters' => ['q' => $q, 'subject' => $subject, 'rating' => $rating !== null ? $str('rating') : '', 'exp' => $exp !== null ? (string) $exp : '', 'sort' => $sort],
            'subjects' => StudentController::SUBJECTS,
            'hasFilters' => $q !== '' || $subject !== '' || $rating !== null || $exp !== null,
            'canEnroll' => $role === 'student',
            'isGuest' => $role === null,
        ]);
    }
}
