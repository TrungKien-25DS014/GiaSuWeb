<?php

namespace App\Http\Controllers;

use App\Models\TeacherProfile;
use Illuminate\Http\Request;

abstract class Controller
{
    /** Hồ sơ gia sư của người đang đăng nhập (403 nếu không phải gia sư). */
    protected function teacherOf(Request $request): TeacherProfile
    {
        $teacher = $request->user()->teacherProfile;
        abort_if(! $teacher, 403, 'Bạn không có hồ sơ gia sư');

        return $teacher;
    }

    /** Gia sư đủ điều kiện dạy (hồ sơ đã được Admin duyệt); ngược lại trả 403 kèm lý do cụ thể. */
    protected function teacherWhoCanTeach(Request $request): TeacherProfile
    {
        $teacher = $this->teacherOf($request);

        abort_if(! $teacher->isApproved(), 403, 'Hồ sơ gia sư chưa được duyệt');

        return $teacher;
    }

    protected function perPage(Request $request, int $default = 20, int $max = 50): int
    {
        return max(1, min($max, (int) $request->query('per_page', $default)));
    }
}
