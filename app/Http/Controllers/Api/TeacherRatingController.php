<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CourseSession;
use App\Models\Enrollment;
use App\Services\RatingService;
use Illuminate\Http\Request;

class TeacherRatingController extends Controller
{
    public function __construct(protected RatingService $ratingService) {}

    // POST /teacher-ratings — một lượt cho mỗi buổi live đã kết thúc
    public function store(Request $request)
    {
        $data = $request->validate([
            'enrollment_id' => 'required|uuid|exists:enrollments,id',
            'course_session_id' => 'required|uuid|exists:course_sessions,id',
            'stars' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:2000',
        ]);

        $enrollment = Enrollment::with('course')->findOrFail($data['enrollment_id']);
        abort_if($enrollment->student_id !== $request->user()->id, 403);
        $session = CourseSession::findOrFail($data['course_session_id']);

        return response()->json(
            $this->ratingService->addRating($enrollment, $session, $data['stars'], $data['comment'] ?? null),
            201
        );
    }
}
