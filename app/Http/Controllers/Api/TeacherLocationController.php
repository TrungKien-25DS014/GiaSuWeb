<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TeacherLocation;
use App\Services\TeacherMapService;
use Illuminate\Http\Request;

class TeacherLocationController extends Controller
{
    // FR-6: bản đồ gia sư realtime + bộ lọc (môn, đánh giá, đang livestream, bán kính)
    public function index(Request $request)
    {
        $request->validate([
            'min_rating' => 'nullable|numeric|between:0,5',
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
            'radius_km' => 'nullable|numeric|min:0.1|max:500',
            'include_offline' => 'nullable|boolean',
            'subject' => 'nullable|string|max:100',
            'live_now' => 'nullable|boolean',
        ]);

        $locations = app(TeacherMapService::class)->locations($request->only(['min_rating', 'subject', 'live_now', 'lat', 'lng', 'radius_km', 'include_offline']));

        return response()->json($locations);
    }

    // Teacher cập nhật vị trí (REST fallback; có thể thay bằng WebSocket). Mỗi gia sư đúng 1 dòng.
    public function update(Request $request)
    {
        $teacher = $this->teacherOf($request);
        abort_if(! $teacher->isApproved(), 403, 'Hồ sơ gia sư chưa được duyệt');

        $data = $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
            'is_online' => 'required|boolean',
        ]);

        $location = TeacherLocation::updateOrCreate(
            ['teacher_id' => $teacher->id],
            ['lat' => $data['lat'], 'lng' => $data['lng'], 'is_online' => $data['is_online'], 'updated_at' => now()]
        );

        return response()->json($location);
    }

}
