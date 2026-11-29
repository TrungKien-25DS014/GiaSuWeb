<?php

namespace App\Http\Controllers;

/**
 * Các trang khu vực Admin. Quyền truy cập do middleware `role:admin` trong routes/web.php bảo vệ;
 * các thao tác duyệt/cấu hình đi qua /api/admin/* (AJAX) cũng được bảo vệ bằng cùng middleware.
 */
class AdminController extends Controller
{
    public function dashboard()
    {
        return view('admin.dashboard');
    }

    public function users()
    {
        return view('admin.users');
    }

    public function teachers()
    {
        // Đã gộp vào trang Quản lý người dùng (bộ lọc vai trò = Gia sư)
        return redirect()->route('admin.users', ['role' => 'teacher']);
    }

    public function approvals()
    {
        return view('admin.approvals');
    }

    public function monitor()
    {
        return view('admin.monitor');
    }

    public function config()
    {
        return view('admin.config');
    }
}
