<?php

/*
|--------------------------------------------------------------------------
| Tham số nghiệp vụ của GiaSuWeb (lớp học live, bản đồ, khóa tài khoản theo rating)
|--------------------------------------------------------------------------
| - Nhóm "defaults" là giá trị mặc định của bảng system_configs (Admin chỉnh được qua
|   /api/admin/config). SystemConfigSeeder nạp các giá trị này vào DB lần đầu.
*/

return [
    'live' => [
        // Giá trị âm tắt giới hạn thời điểm bắt đầu sớm; mặc định vẫn là 30 phút.
        'open_before_minutes' => (int) env('GIASU_LIVE_OPEN_BEFORE_MINUTES', 30),
        // Sau giờ hẹn + N phút mà chưa Live => coi là bỏ lỡ (scheduler).
        'missed_buffer_minutes' => 180,
        // Phiên live quên bấm "Kết thúc" sẽ bị hệ thống tự đóng sau N phút.
        'auto_close_minutes' => 300,
    ],

    // Vị trí gia sư không cập nhật quá N phút => coi như offline trên bản đồ.
    'location_stale_minutes' => 15,

    // Một tài khoản được coi là "đang online" nếu có hoạt động (heartbeat/request) trong N phút gần nhất.
    'presence_minutes' => 5,

    // Bản đồ trang chủ có hiện thêm gia sư NGOẠI TUYẾN (marker đỏ, vị trí cuối cùng đã biết) hay không.
    // Đặt false (GIASU_MAP_SHOW_OFFLINE=false) nếu muốn chỉ công khai vị trí gia sư đang online.
    'map_show_offline' => (bool) env('GIASU_MAP_SHOW_OFFLINE', true),

    // Tên thương hiệu hiển thị trong email (đổi bằng GIASU_BRAND trong .env).
    'brand' => env('GIASU_BRAND', 'GiaSuWeb'),

    // Thông tin điền vào Điều khoản / Chính sách (để trống => hiện placeholder [..] màu nổi bật trong văn bản).
    'legal' => [
        'entity' => env('GIASU_LEGAL_ENTITY'),
        'contact_email' => env('GIASU_CONTACT_EMAIL'),
        'effective_date' => env('GIASU_LEGAL_EFFECTIVE_DATE'),
    ],

    // Tự tạo liên kết public/storage khi khởi động nếu thiếu (xem App\Support\PublicStorageLink).
    'auto_storage_link' => (bool) env('GIASU_AUTO_STORAGE_LINK', true),

    'defaults' => [
        'abandon_threshold' => [3, 'Số buổi live bị bỏ lỡ tối đa; vượt quá mức này khóa học bị xem là "nghỉ ngang".'],
        'min_session_minutes' => [120, 'Thời lượng tối thiểu (phút) để một buổi live được tính hợp lệ.'],
        'suspension_min_days' => [30, 'Số ngày khóa tài khoản tối thiểu (rating trung bình 2 sao).'],
        'suspension_max_days' => [90, 'Số ngày khóa tài khoản tối đa (rating trung bình 1 sao).'],
        'material_access_grace_months' => [2, 'Số tháng ân hạn xem tài liệu sau khi khóa học nghỉ ngang.'],
    ],
];
