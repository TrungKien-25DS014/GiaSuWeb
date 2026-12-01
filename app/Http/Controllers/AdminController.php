<?php

namespace App\Http\Controllers;

use App\Models\SiteBanner;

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
        $banners = SiteBanner::with('updater:id,full_name')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('slot');

        return view('admin.config', [
            'slots' => SiteBanner::SLOTS,
            'banners' => $banners,
            'maxKb' => AdminBannerController::MAX_KB,
        ]);
    }
}
