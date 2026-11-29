<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SystemConfig;

/** Tham số công khai cho FE hiển thị (ngưỡng nghỉ ngang, thời lượng buổi live hợp lệ...). */
class ConfigController extends Controller
{
    public function publicConfig()
    {
        return response()->json([
            'abandon_threshold' => (int) SystemConfig::getValue('abandon_threshold'),
            'min_session_minutes' => (int) SystemConfig::getValue('min_session_minutes'),
            'material_access_grace_months' => (int) SystemConfig::getValue('material_access_grace_months'),
            // Dùng cho nút "Live" 3 trạng thái ở trang chi tiết khóa học (mục 5.2)
            'live_open_before_minutes' => (int) config('giasu.live.open_before_minutes'),
            'live_missed_buffer_minutes' => (int) config('giasu.live.missed_buffer_minutes'),
        ]);
    }
}
