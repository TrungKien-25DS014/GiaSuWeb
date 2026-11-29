<?php

namespace App\Http\Controllers;

use App\Services\StudentScheduleService;
use Illuminate\Http\Request;

/** Trang "Thời khóa biểu" của học sinh. Route nằm trong nhóm role:student; dữ liệu chỉ của chính người đăng nhập. */
class StudentScheduleController extends Controller
{
    public function index(Request $request, StudentScheduleService $schedule)
    {
        // ?week=YYYY-MM-DD (ngày bất kỳ trong tuần). Sai định dạng -> tuần hiện tại, không báo lỗi.
        $week = (string) $request->query('week', '');

        return view('student.schedule', [
            'payload' => $schedule->payload($request->user(), $week !== '' ? $week : null),
        ]);
    }
}
