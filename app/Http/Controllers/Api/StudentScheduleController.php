<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StudentScheduleService;
use Illuminate\Http\Request;

/** GET /api/my-schedule?week=YYYY-MM-DD: dữ liệu thời khóa biểu một tuần (cho chuyển tuần không tải lại trang). */
class StudentScheduleController extends Controller
{
    public function index(Request $request, StudentScheduleService $schedule)
    {
        $data = $request->validate(['week' => 'nullable|date_format:Y-m-d']);

        return response()->json($schedule->payload($request->user(), $data['week'] ?? null));
    }
}
