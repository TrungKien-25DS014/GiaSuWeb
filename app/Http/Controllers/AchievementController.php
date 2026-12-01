<?php

namespace App\Http\Controllers;

use App\Services\PublicContentService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class AchievementController extends Controller
{
    /** Tổng số người hiển thị mỗi bảng xếp hạng: 3 (podium) + 17 (danh sách hạng 4 – 20). */
    private const BOARD_SIZE = 20;

    // GET /achievements — 2 bảng xếp hạng (học sinh theo số thành tích, gia sư theo rating), dạng podium top 3 + list.
    public function index(Request $request, PublicContentService $content)
    {
        $user = $request->user();
        $isAdminPage = $request->routeIs('admin.achievements');
        $activeTab = $request->query('tab') === 'student' ? 'student' : 'teacher';

        if ($isAdminPage) {
            $leaderboard = $activeTab === 'student'
                ? $content->adminStudentAchievementRanking(20)
                : $content->adminTeacherRanking(20);

            return view('admin.achievements', [
                'activeTab' => $activeTab,
                'leaderboard' => $leaderboard,
                'scoreField' => $activeTab === 'student' ? 'achievements_count' : 'rating_total',
                'stats' => $content->adminAchievementStats(),
            ]);
        }

        // Top 3 (podium) + tối đa 17 người tiếp theo (hạng 4 – 20) = tối đa 20 người mỗi bảng.
        [$studentPodium, $studentList] = $this->splitPodium(
            $content->studentAchievementRanking(self::BOARD_SIZE),
            'achievements_count'
        );

        [$teacherPodium, $teacherList] = $this->splitPodium(
            $content->teacherRanking(self::BOARD_SIZE),
            'rating_total'
        );

        return view('achievement.index', [
            'role' => $user?->role,
            'user' => $user,
            'activeTab' => $activeTab,
            'studentPodium' => $studentPodium,
            'studentList' => $studentList,
            'teacherPodium' => $teacherPodium,
            'teacherList' => $teacherList,
        ]);
    }

    /**
     * Chia 1 danh sách đã sắp giảm dần theo $scoreField thành [podium, list] theo luật (mục 5):
     * - Hạng tính kiểu thi đấu chuẩn (1,2,2,4,...): rank = 1 + số bản ghi có điểm CAO HƠN bản ghi này.
     * - Podium = mọi bản ghi có rank <= 3 (nên nếu nhiều người cùng điểm ở ranh giới hạng 3,
     *   TẤT CẢ được đưa lên podium — có thể nhiều hơn 3 người).
     * - Ranh giới hạng 20/21 KHÔNG áp dụng luật mở rộng này: danh sách đầu vào đã bị cắt cứng ở
     *   đúng 20 bản ghi (theo tie-break) từ tầng Service/DB, nên không cần xử lý gì thêm ở đây.
     *
     * @return array{0: Collection, 1: Collection} [$podium, $list]
     */
    private function splitPodium(Collection $ranked, string $scoreField): array
    {
        $ranked = $ranked->values();

        $withRank = $ranked->map(function ($item) use ($ranked, $scoreField) {
            $item->setAttribute('rank', 1 + $ranked->where($scoreField, '>', $item->{$scoreField})->count());

            return $item;
        });

        $podium = $withRank->filter(fn ($item) => $item->rank <= 3)->values();
        $list = $withRank->filter(fn ($item) => $item->rank > 3)->values();

        return [$podium, $list];
    }
}