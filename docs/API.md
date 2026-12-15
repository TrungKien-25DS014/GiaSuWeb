# Tài liệu API – Gia Sư Web

Base URL: `http://laravel.test/api` (tuỳ vhost). Mọi response là JSON (`Content-Type: application/json`).

## 1. Quy ước chung

| Nội dung | Quy ước |
|---|---|
| Xác thực | `Authorization: Bearer <token>` (Laravel Sanctum). Token nhận từ `/auth/login` hoặc từ `/auth/register` khi đăng ký học sinh, hết hạn sau 7 ngày (`SANCTUM_TOKEN_EXPIRATION_MINUTES`). |
| ID | UUID (chuỗi 36 ký tự). Truyền id không phải UUID → `404`. |
| Thời gian | ISO-8601 (UTC). Múi giờ nghiệp vụ của server: `Asia/Ho_Chi_Minh`. Khi gửi ngày giờ dạng `2026-10-01 19:30:00` server hiểu là giờ Việt Nam. |
| Phân trang | Endpoint danh sách trả `{ data: [...], current_page, last_page, per_page, total, ... }`. Tham số: `page`, `per_page` (≤ 50). |
| Quyền | `401` chưa đăng nhập/token hết hạn · `403` sai vai trò hoặc tài khoản bị khóa/cấm · `404` không thấy · `409` sai trạng thái nghiệp vụ · `422` dữ liệu không hợp lệ · `429` quá giới hạn request. |

Lỗi validate (`422`):

```json
{ "message": "The email field is required.", "errors": { "email": ["The email field is required."] } }
```

Lỗi nghiệp vụ (`403/404/409`): `{ "message": "Nội dung tiếng Việt hiển thị được cho người dùng" }`.

## 2. Vòng đời nghiệp vụ

### Cộng đồng

Học sinh, gia sư và Admin có thể đăng bài chữ kèm tối đa 10 ảnh/tài liệu, tối đa 10 MiB mỗi tệp. Hỗ trợ JPG/JPEG, PNG, WebP, PDF, DOCX, XLSX và PPTX; video không được hỗ trợ. Bài mới hoặc bài đã chỉnh sửa đều ở trạng thái chờ Admin duyệt. Tác giả có thể sửa/xóa bài của mình; sửa bài đã duyệt sẽ đưa bài về chờ duyệt. Bài đã duyệt hỗ trợ bình luận và 6 cảm xúc: thích, yêu thích, haha, wow, buồn, tức giận.

API: `POST /community/posts` (multipart/form-data), `PUT /community/posts/{post}` (JSON) hoặc `POST /community/posts/{post}/edit` (multipart/form-data), `DELETE /community/posts/{post}`, `POST /community/posts/{post}/reaction` (`{"reaction":"love"}` hoặc `null` để gỡ), `GET /community/attachments/{attachment}`. Tệp được lưu riêng tư và chỉ đọc được khi bài đã duyệt hoặc người xem là tác giả/Admin.

### 2.1 Gia sư

`POST /auth/register {role: teacher}` trả `201` với hồ sơ `pending` và thông báo chờ duyệt. Token của gia sư được cấp qua `/auth/login` sau khi hồ sơ được duyệt. Trên web, gia sư đăng ký xong vẫn là khách. Admin xử lý hồ sơ qua `/admin/teacher-approvals/{id}/approve|reject` hoặc `/admin/teachers/{id}`. Gia sư nhận kết quả qua email. API đăng nhập trả `403` khi hồ sơ đang chờ duyệt hoặc bị từ chối.

**Phần 4 — duyệt hồ sơ gia sư:** trang `/admin/approvals` (tab Hồ sơ gia sư) mở hộp thoại chi tiết đầy đủ (tài khoản, hồ sơ, giấy tờ xem qua URL có chữ ký, OCR và duyệt từng chứng chỉ). `approve` gửi email `TeacherApprovedMail`; `reject` nhận `{note}` **bắt buộc 10–1000 ký tự**, lưu vào `review_note`, tạo thông báo `teacher.profile_rejected` và gửi email `TeacherRejectedMail` kèm lý do. Hai thao tác khóa dòng trong transaction (409 nếu đã xử lý) nên mỗi lần chuyển trạng thái gửi đúng một email; lỗi mail chỉ ghi log. `PUT /admin/teachers/{id}` cùng quy tắc: đổi sang `rejected` bắt buộc `review_note` 10–1000 ký tự (422 nếu thiếu), đổi sang `approved`/`rejected` gửi mail đúng một lần. Hiện chưa có luồng gia sư nộp lại hồ sơ sau khi bị từ chối.

### 2.2 Đăng ký khóa học (học sinh → khóa học)

```
Học sinh  POST /enrollments {course_id}        → enrollment `pending_confirmation` (gia sư nhận thông báo)
Gia sư    POST /enrollments/{id}/confirm       → `active`   (học sinh nhận thông báo, được xem tài liệu & vào lớp)
Gia sư    POST /enrollments/{id}/reject        → `rejected` (học sinh nhận thông báo, có thể đăng ký lại)
Hệ thống  khóa đã bắt đầu mà chưa xác nhận     → tự `rejected` (scheduler `schedule:expire-stale-enrollments`)
```

Chỉ đăng ký được khi khóa `published`, chưa bắt đầu, còn chỗ và gia sư đủ điều kiện dạy; đăng ký trùng → `409`. Sau khi học hết các buổi → `completed`.

### 2.3 Buổi live (chung cho cả lớp)

Gia sư bấm `start-live` (sớm tối đa 30 phút so với giờ hẹn) → học sinh `active` gọi `join`. `end-live`: đủ `min_session_minutes` (mặc định 120') → buổi `completed`; ngắn hơn → `missed`. Scheduler đánh dấu `missed` các buổi quá hạn mà không có live.

Cấu hình webhook trong dự án LiveKit trỏ tới URL HTTPS công khai `/api/livekit/webhook`, dùng cùng API key và secret với ứng dụng. `room_finished` chốt phiên theo thời điểm LiveKit đóng phòng. `egress_ended` lưu bản ghi hoàn tất. Nút **Kết thúc** và scheduler vẫn xử lý được khi webhook không tới.

### 2.4 Nghỉ ngang

Số buổi `missed` vượt `abandon_threshold` (mặc định 3) → khóa đóng (`abandoned_at`), học sinh chuyển `abandoned` và được xem tài liệu thêm `material_access_grace_months` tháng, các buổi chưa dạy bị hủy.

### 2.5 Khóa tài khoản theo đánh giá

Cuối tháng, rating trung bình của gia sư ≤ 2 sao → tài khoản `suspended` từ `suspension_min_days` đến `suspension_max_days` ngày (Admin mở khóa thủ công được qua `PATCH /admin/users/{id}/status`).

**Phần 4 — khóa tài khoản do Admin:** `PATCH /admin/users/{id}/status`
- `{status:"active"}` — mở khóa (đóng mọi đợt khóa, gửi thông báo + email "đã mở khóa").
- `{status:"suspended", reason, duration_days}` hoặc `{status:"suspended", reason, until}` — khóa có thời hạn (1–365 ngày, hoặc ISO-8601 trong tương lai, tối đa 365 ngày). `reason` bắt buộc ≥ 5 ký tự (≤ 1000).
- `{status:"banned", reason}` — khóa vĩnh viễn (không có ngày mở, chỉ admin mở lại).
Thông tin lưu ở bảng `user_suspensions` (lịch sử; `suspended_until = null` là vĩnh viễn). Người bị khóa nhận email, thông báo trong web (`account.suspended`) và thấy thời hạn + lý do khi đăng nhập (web và API) hoặc dùng phiên cũ. Danh sách/chi tiết `GET /admin/users` trả thêm `suspension` {reason, permanent, suspended_from, suspended_until, suspended_by_name}. `php artisan schedule:lift-suspensions` (mỗi giờ) mở khóa có thời hạn đã hết hạn rồi mới xử lý khóa theo rating; tài khoản chỉ được mở khi **cả khóa admin và khóa rating đều hết hiệu lực**, khóa vĩnh viễn không bao giờ tự mở.

## 3. Danh sách endpoint (94)


### Công khai (17)

| Method | Path | Handler |
|---|---|---|
| GET | `/achievements/public` | AchievementController@publicIndex |
| GET | `/achievements/students/{user}` | AchievementController@publicStudentShow |
| POST | `/auth/forgot-password` | AuthController@forgotPassword |
| POST | `/auth/login` | AuthController@login |
| POST | `/auth/register` | AuthController@register |
| POST | `/auth/reset-password` | AuthController@resetPassword |
| GET | `/community/posts` | CommunityController@index |
| GET | `/community/posts/{post}/comments` | CommunityController@comments |
| GET | `/community/attachments/{attachment}` | CommunityController@attachment |
| GET | `/config/public` | ConfigController@publicConfig |
| GET | `/courses` | CourseController@index |
| GET | `/courses/{course}` | CourseController@show |
| GET | `/health` | HealthController |
| GET | `/materials/{material}/file` | CourseMaterialController@file |
| GET | `/teacher-documents/{document}/file` | TeacherProfileController@documentFile |
| GET | `/teacher-locations` | TeacherLocationController@index |
| GET | `/teachers/{teacherProfile}` | TeacherProfileController@publicShow |
| GET | `/teachers/{teacherProfile}/reviews` | TeacherProfileController@publicReviews |

### Đăng nhập (mọi vai trò) (12)

| Method | Path | Handler |
|---|---|---|
| POST | `/auth/change-password` | AuthController@changePassword |
| POST | `/auth/logout` | AuthController@logout |
| GET | `/auth/me` | AuthController@me |
| PATCH | `/auth/me` | AuthController@updateMe |
| GET | `/community/my-posts` | CommunityController@mine |
| POST | `/community/posts` | CommunityController@store |
| PUT | `/community/posts/{post}` | CommunityController@update |
| POST | `/community/posts/{post}/edit` | CommunityController@update |
| DELETE | `/community/posts/{post}` | CommunityController@destroy |
| POST | `/community/posts/{post}/reaction` | CommunityController@react |
| POST | `/community/posts/{post}/comments` | CommunityController@comment |
| POST | `/community/posts/{post}/like` | CommunityController@toggleLike |
| GET | `/enrollments/{enrollment}` | EnrollmentController@show |
| GET | `/notifications` | NotificationController@index |
| POST | `/notifications/read-all` | NotificationController@markAllRead |
| POST | `/notifications/{notification}/read` | NotificationController@markRead |

### Student (8)

| Method | Path | Handler |
|---|---|---|
| GET | `/achievements` | AchievementController@index |
| POST | `/achievements` | AchievementController@store |
| POST | `/course-sessions/{session}/join` | CourseSessionController@join |
| GET | `/course-sessions/{session}/recording` | CourseSessionController@recording |
| POST | `/enrollments` | EnrollmentController@store |
| GET | `/enrollments/{enrollment}/materials` | CourseMaterialController@indexForStudent |
| GET | `/my-courses` | EnrollmentController@myCourses |
| GET | `/my-schedule?week=YYYY-MM-DD` | StudentScheduleController@index (thời khóa biểu của học sinh đang đăng nhập, theo tuần; `week` là ngày bất kỳ trong tuần, sai định dạng → 422) |
| POST | `/teacher-ratings` | TeacherRatingController@store |

### Teacher (24)

| Method | Path | Handler |
|---|---|---|
| PATCH | `/course-sessions/{session}` | CourseSessionController@update |
| POST | `/course-sessions/{session}/end-live` | CourseSessionController@endLive |
| POST | `/course-sessions/{session}/start-live` | CourseSessionController@startLive |
| POST | `/courses` | CourseController@store |
| PUT | `/courses/{course}` | CourseController@update |
| GET | `/courses/{course}/materials` | CourseMaterialController@indexForTeacher |
| POST | `/courses/{course}/materials` | CourseMaterialController@store |
| DELETE | `/courses/{course}/materials/{material}` | CourseMaterialController@destroy |
| POST | `/courses/{course}/publish` | CourseController@publish |
| POST | `/courses/{course}/thumbnail` | CourseController@uploadThumbnail |
| POST | `/courses/{course}/unpublish` | CourseController@unpublish |
| GET | `/enrollments/pending` | EnrollmentController@pendingForTeacher |
| POST | `/enrollments/{enrollment}/confirm` | EnrollmentController@confirm |
| POST | `/enrollments/{enrollment}/reject` | EnrollmentController@reject |
| PUT | `/teacher-locations` | TeacherLocationController@update |
| GET | `/teacher/courses` | CourseController@mine |
| GET | `/teacher/documents` | TeacherProfileController@documents |
| POST | `/teacher/documents` | TeacherProfileController@uploadDocument |
| DELETE | `/teacher/documents/{document}` | TeacherProfileController@deleteDocument |
| GET | `/teacher/enrollments` | EnrollmentController@teacherEnrollments |
| GET | `/teacher/profile` | TeacherProfileController@show |
| PUT | `/teacher/profile` | TeacherProfileController@update |
| PATCH | `/teacher/profile-full` | TeacherProfileController@updateFull |
| GET | `/teacher/sessions/upcoming` | CourseSessionController@upcoming |

**Ghi chú (Phần 3 – phía gia sư)**

- **Định nghĩa "buổi dạy sắp tới"** (dùng chung cho trang chủ gia sư, số liệu hero, `GET /teacher/sessions/upcoming` và `GET /teacher/sessions/calendar`; xem `CourseSession::upcomingOf()`): buổi `scheduled` của khóa **đang mở** (`courses.status = published`), từ (bây giờ − `giasu.live.missed_buffer_minutes`) trở đi. Buổi đã qua giờ hẹn nhưng còn trong thời gian đệm vẫn hiện, với `state = overdue` ("Quá giờ, chưa bắt đầu"). Khóa chờ duyệt, bị từ chối, nháp, đã đóng không được tính. `GET /teacher/sessions/calendar` dùng cùng quy tắc khóa, nhưng trả cả buổi đã hoàn tất/bỏ lỡ (không trả buổi `cancelled`).
- Bổ sung (không đổi khóa cũ) cho mỗi buổi của `upcoming` và `calendar`: `state` (`upcoming|overdue|live|completed|missed`), `state_label`; riêng `calendar` thêm `end_time` (`H:i`, theo giờ ứng dụng) và `end_estimated` (true nếu là giờ kết thúc dự kiến = giờ bắt đầu + `min_session_minutes`).
- **`POST /courses`** (hợp đồng cũ, JSON) vẫn tạo khóa `draft` + các buổi học. Hợp đồng mới (modal "Đăng ký môn dạy"): gửi `multipart/form-data` kèm tùy chọn `document_file`, `video_file` **hoặc** `video_url`, và `submit=1` → khóa, buổi học, tài liệu và việc **gửi duyệt** (`draft` + `approval_status = pending`, thông báo cho Admin) là **một thao tác nguyên tử**: lỗi ở bất kỳ bước nào thì không lưu gì (kể cả file). Yêu cầu bấm hai lần liên tiếp trả `429`. Giờ gửi dạng ISO UTC (`...Z`) được quy đổi về múi giờ ứng dụng trước khi lưu.
- Khóa bị Admin từ chối: ngoài thông báo trong ứng dụng, hệ thống gửi email (`CourseRejectedMail`) kèm lý do cho gia sư.

### Admin (28)

| Method | Path | Handler |
|---|---|---|
| GET | `/admin/achievements` | AchievementApprovalController@index |
| POST | `/admin/achievements/{achievement}/approve` | AchievementApprovalController@approve |
| POST | `/admin/achievements/{achievement}/reject` | AchievementApprovalController@reject |
| GET | `/admin/config` | ConfigController@index |
| PUT | `/admin/config` | ConfigController@update |
| POST | `/admin/course-sessions/{session}/complete` | CourseSessionController@complete |
| POST | `/admin/course-sessions/{session}/mark-missed` | CourseSessionController@markMissed |
| GET | `/admin/monitor/abandoned-courses` | MonitorController@abandonedCourses |
| GET | `/admin/monitor/abandoned-enrollments` | MonitorController@abandonedEnrollments |
| GET | `/admin/monitor/summary` | MonitorController@summary |
| GET | `/admin/posts` | PostApprovalController@index |
| POST | `/admin/posts/{post}/approve` | PostApprovalController@approve |
| POST | `/admin/posts/{post}/reject` | PostApprovalController@reject |
| GET | `/admin/teacher-approvals` | TeacherApprovalController@index |
| POST | `/admin/teacher-approvals/{teacher}/approve` | TeacherApprovalController@approve |
| POST | `/admin/teacher-approvals/{teacher}/reject` | TeacherApprovalController@reject |
| POST | `/admin/teacher-documents/{document}/approve` | TeacherApprovalController@approveDocument |
| POST | `/admin/teacher-documents/{document}/reject` | TeacherApprovalController@rejectDocument |
| GET | `/admin/teachers` | TeacherManagementController@index |
| POST | `/admin/teachers` | TeacherManagementController@store |
| DELETE | `/admin/teachers/{teacher}` | TeacherManagementController@destroy |
| PUT | `/admin/teachers/{teacher}` | TeacherManagementController@update |
| GET | `/admin/users` | UserController@index |
| POST | `/admin/users` | UserController@store |
| DELETE | `/admin/users/{user}` | UserController@destroy |
| GET | `/admin/users/{user}` | UserController@show |
| PUT | `/admin/users/{user}` | UserController@update |
| PATCH | `/admin/users/{user}/status` | UserController@updateStatus |

## 4. Ví dụ

### Đăng ký / đăng nhập

```http
POST /api/auth/register
{ "full_name": "Nguyễn Văn A", "email": "a@example.com", "password": "Secret123", "password_confirmation": "Secret123", "role": "student" }
```

### Gia sư tạo khóa học

```http
POST /api/courses            (Bearer token gia sư đã được duyệt)
{ "subject": "Vật lý 11", "description": "...", "num_live_sessions": 5, "max_students": 12 }
```

### Học sinh đăng ký khóa học

```http
POST /api/enrollments        (Bearer token học sinh)
{ "course_id": "<uuid>" }
```

### Admin thêm gia sư

```http
POST /api/admin/teachers     (Bearer token admin)
{ "full_name": "Cô Hoa", "email": "hoa@example.com", "password": "Secret123", "subjects": "Toán, Lý", "experience_years": 5 }
```

### Cập nhật tham số hệ thống (Admin)

```http
PUT /api/admin/config
{ "configs": { "abandon_threshold": 5, "min_session_minutes": 90 } }
```

## 5. Bảo mật dữ liệu công khai

- `email`, `phone`, `birth_year` của người dùng **không bao giờ** xuất hiện trong endpoint công khai (khóa học, bản đồ, cộng đồng, thành tích, trang gia sư). Chỉ chủ tài khoản (`/auth/me`) và Admin thấy.
- Ghi chú duyệt hồ sơ (`review_note`) chỉ trả cho chính gia sư và Admin.
- Link tài liệu/video gốc không nằm trong JSON khóa học; chỉ cấp sau khi có quyền, dưới dạng URL ký hết hạn 30 phút, và được **kiểm tra lại quyền** khi tải.
