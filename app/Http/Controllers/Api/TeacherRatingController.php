<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Services\RatingService;
use Illuminate\Http\Request;

class TeacherRatingController extends Controller
{
    public function __construct(protected RatingService $ratingService) {}

    // POST /teacher-ratings — FR-12 (chấm lại trong cùng tháng = cập nhật)
    public function store(Request $request)
    {
        $data = $request->validate([
            'enrollment_id' => 'required|uuid|exists:enrollments,id',
            'stars' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:2000',
        ]);

        $enrollment = Enrollment::with('course')->findOrFail($data['enrollment_id']);
        abort_if($enrollment->student_id !== $request->user()->id, 403);
        abort_unless(in_array($enrollment->status, ['active', 'completed', 'abandoned'], true), 409, 'Chưa thể đánh giá');

        return response()->json($this->ratingService->addRating($enrollment, $data['stars'], $data['comment'] ?? null), 201);
    }
}
