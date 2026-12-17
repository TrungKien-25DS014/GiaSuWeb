# CHƯƠNG 2. PHÂN TÍCH VÀ THIẾT KẾ HỆ THỐNG

## 2.1. Phân tích yêu cầu

### 2.1.1. Xác định các tác nhân (Actors)

Tác nhân (Actor) là vai trò mà người dùng hoặc thành phần bên ngoài đảm nhiệm khi tương tác với hệ thống GiaSuWeb. Dựa trên cơ chế xác thực, phân quyền bằng middleware (`guest`, `auth`, `auth:sanctum`, `active`, `presence`, `role:student`, `role:teacher`, `role:admin`) và tập lệnh lập lịch (`routes/console.php`) trong mã nguồn, hệ thống có năm tác nhân chính được trình bày trong Bảng 2.1.

Trong tài liệu này, thuật ngữ "Học viên" dùng trong báo cáo tương ứng với nhãn "Học sinh" trên bộ sơ đồ Use Case và giá trị vai trò `student` trong cơ sở dữ liệu.

*Bảng 2.1. Danh sách các tác nhân và phạm vi quyền hạn trong hệ thống*

| STT | Tác nhân | Vai trò trong mã nguồn / Middleware | Phạm vi chức năng và quyền hạn |
| :--- | :--- | :--- | :--- |
| 1 | Khách (Guest) | Chưa đăng nhập (`guest` đối với nhóm xác thực; công khai đối với trang tra cứu) | Xem trang chủ, danh sách và bản đồ gia sư công khai, tra cứu khóa học đã xuất bản, xem bảng tin cộng đồng và bảng vinh danh thành tích. Có thể đăng ký tài khoản học viên, nộp hồ sơ đăng ký gia sư và gửi yêu cầu đặt lại mật khẩu. |
| 2 | Học viên (Học sinh) | `role = student` (`auth` / `auth:sanctum`, `active`, `presence`, `role:student`) | Tìm kiếm gia sư trên bản đồ, đăng ký khóa học đang mở, theo dõi trạng thái đơn đăng ký và danh sách khóa đã ghi danh, xem thời khóa biểu theo tuần, điểm danh hằng ngày, tham gia phòng học trực tuyến LiveKit khi đơn ở trạng thái `active`, xem lại tài liệu và bản ghi buổi học, đánh giá gia sư sau buổi học hoàn tất, gửi thành tích học tập và tham gia cộng đồng. |
| 3 | Gia sư | `role = teacher` (`auth` / `auth:sanctum`, `active`, `presence`, `role:teacher`) | Chỉ được đăng nhập khi hồ sơ có `review_status = approved` và tài khoản đang `active`. Được cập nhật hồ sơ giảng dạy, vị trí trên bản đồ và giấy tờ/chứng chỉ; tạo, chỉnh sửa và gửi duyệt khóa học; chuẩn bị buổi học và tải tài liệu; xác nhận hoặc từ chối đơn đăng ký học; mở, điều hành và kết thúc buổi dạy trực tuyến trên LiveKit; theo dõi lịch dạy và đánh giá từ học viên. |
| 4 | Quản trị viên (Admin) | `role = admin` (`auth` / `auth:sanctum`, `active`, `presence`, `role:admin`) | Tài khoản được khởi tạo qua lệnh `php artisan admin:create` hoặc do quản trị viên hiện có tạo. Có quyền xét duyệt hoặc từ chối hồ sơ gia sư, chứng chỉ gia sư, khóa học, bài viết cộng đồng và thành tích học viên; quản lý tài khoản người dùng (tạo, sửa, xóa, khóa có thời hạn, khóa vĩnh viễn, mở khóa); theo dõi thống kê tổng quan, giám sát khóa học nghỉ ngang; quản lý banner và điều chỉnh tham số cấu hình trong bảng `system_configs`. |
| 5 | Hệ thống / Scheduler | Tập lệnh nền khai báo trong `routes/console.php`, chạy qua `php artisan schedule:run` và tác vụ `afterResponse` | Tự động thực thi các tác vụ định kỳ: quét buổi học bị bỏ lỡ và đóng phiên live bị bỏ quên (mỗi 10 phút), từ chối đơn đăng ký còn chờ của khóa đã bắt đầu (mỗi 5 phút), nhắc lịch buổi live sắp diễn ra (mỗi 5 phút), mở khóa các tài khoản tạm khóa đã hết hạn (mỗi giờ), xóa bản ghi S3 còn tồn của khóa đã đóng (mỗi giờ), dọn token Sanctum hết hạn (hằng ngày) và gọi dịch vụ Gemini OCR sau khi trả phản hồi tải chứng chỉ. |

Bên cạnh năm tác nhân chính trên, hệ thống còn tương tác với ba dịch vụ bên ngoài gồm: LiveKit Cloud (tổ chức phòng học trực tuyến, cấp token JWT và ghi hình Egress qua webhook), dịch vụ lưu trữ S3 (lưu tệp ghi hình buổi học), dịch vụ SMTP (gửi email thông báo duyệt hồ sơ, từ chối khóa học, khóa/mở khóa tài khoản, đặt lại mật khẩu) và Google Gemini API (trích xuất nội dung gợi ý từ ảnh chứng chỉ).

### 2.1.2. Tổng hợp yêu cầu hệ thống

#### a) Yêu cầu chức năng theo tác nhân

Các nhóm yêu cầu chức năng của hệ thống được tổng hợp theo từng tác nhân trong Bảng 2.2, bám sát các tuyến xử lý đã triển khai trong `routes/web.php`, `routes/api.php` và `routes/console.php`.

*Bảng 2.2. Tổng hợp các nhóm yêu cầu chức năng của hệ thống*

| Tác nhân | Mã nhóm | Nhóm yêu cầu chức năng | Nội dung xử lý chính |
| :--- | :--- | :--- | :--- |
| Khách | FR-G1 | Xác thực và đăng ký | Đăng ký tài khoản học viên; nộp hồ sơ đăng ký gia sư kèm giới thiệu, kinh nghiệm, ảnh CV và tối đa 5 ảnh chứng chỉ; đăng nhập; yêu cầu và thực hiện đặt lại mật khẩu qua email. |
| Khách, Học viên | FR-G2 | Tra cứu công khai | Tìm kiếm và lọc gia sư theo môn dạy, tổng số sao, trạng thái trực tuyến hoặc bán kính trên bản đồ Leaflet; tra cứu danh sách và chi tiết khóa học đã xuất bản; xem bảng tin cộng đồng và bảng vinh danh thành tích. |
| Học viên | FR-S1 | Đăng ký và quản lý khóa học | Gửi đơn đăng ký khóa học đang mở và chưa bắt đầu; theo dõi trạng thái đơn (`pending_confirmation`, `active`, `rejected`, `completed`, `abandoned`); xem chi tiết khóa đã ghi danh và thời khóa biểu theo tuần. |
| Học viên | FR-S2 | Học trực tuyến và học liệu | Tham gia phòng học trực tuyến LiveKit khi đơn ở trạng thái `active` và phòng đang mở; xem hoặc tải tài liệu khóa học, tài liệu từng buổi live và bản ghi buổi học còn hiệu lực. |
| Học viên | FR-S3 | Đánh giá và tương tác | Chấm điểm từ 1 đến 5 sao kèm nhận xét một lần cho mỗi buổi học đã hoàn tất; điểm danh hằng ngày để ghi nhận chuỗi ngày học; gửi minh chứng thành tích để quản trị viên xét duyệt; đăng bài, bình luận và bày tỏ cảm xúc trong cộng đồng. |
| Gia sư | FR-T1 | Hồ sơ, vị trí và giấy tờ | Cập nhật thông tin cá nhân, giới thiệu chuyên môn, môn dạy, số năm kinh nghiệm; cập nhật tọa độ và trạng thái trực tuyến lên bản đồ; tải lên (tối đa 10 tệp) hoặc xóa giấy tờ, chứng chỉ. |
| Gia sư | FR-T2 | Quản lý khóa học và buổi học | Soạn khóa học mới (khai báo môn, mô tả, sĩ số tối đa, số buổi live, lịch từng buổi, tài liệu/video), chỉnh sửa thông tin khóa khi không ở trạng thái chờ duyệt, gửi khóa học chờ quản trị viên duyệt, thêm buổi học và quản lý tài liệu khóa học. |
| Gia sư | FR-T3 | Xử lý ghi danh và dạy trực tuyến | Xem danh sách đơn đăng ký chờ xác nhận; xác nhận hoặc từ chối đơn trước khi khóa học bắt đầu; mở phòng học trực tuyến trong khung giờ quy định, chia sẻ màn hình, quản lý tài liệu ngay trong buổi live và kết thúc buổi học. |
| Quản trị viên | FR-A1 | Xét duyệt nghiệp vụ | Xét duyệt hoặc từ chối hồ sơ gia sư (kèm lý do bắt buộc 10–1000 ký tự), xét duyệt riêng từng chứng chỉ dựa trên ảnh gốc và gợi ý OCR; duyệt hoặc từ chối khóa học chờ duyệt (kèm lý do 5–1000 ký tự); kiểm duyệt bài viết cộng đồng và thành tích học viên. |
| Quản trị viên | FR-A2 | Quản lý tài khoản và kỷ luật | Tìm kiếm, lọc, xem chi tiết, tạo, cập nhật, xóa tài khoản theo điều kiện; khóa tài khoản có thời hạn (1–365 ngày) hoặc vĩnh viễn kèm lý do bắt buộc; mở khóa tài khoản thủ công. |
| Quản trị viên | FR-A3 | Giám sát, thống kê và cấu hình | Xem bảng thống kê tổng quan, danh sách khóa học nghỉ ngang và ghi danh bị ảnh hưởng; quản lý banner theo vị trí hiển thị; cập nhật tham số nghiệp vụ động trong `system_configs`. |
| Hệ thống / Scheduler | FR-SYS | Tác vụ tự động chạy nền | Quét buổi học quá hạn chưa mở và đóng phiên live bị bỏ quên; tự từ chối đơn chờ xác nhận của khóa đã bắt đầu; gửi thông báo nhắc lịch trước giờ live; tự mở khóa tài khoản tạm khóa đã hết hạn; dọn bản ghi S3 của khóa đã đóng; trích xuất OCR ảnh chứng chỉ ở chế độ hậu xử lý. |

#### b) Yêu cầu phi chức năng trọng tâm trong thiết kế kỹ thuật

Các yêu cầu phi chức năng được phản ánh trực tiếp trong kiến trúc xử lý và cơ chế lưu trữ của hệ thống gồm:

1. Bảo mật, xác thực và phân quyền: Mật khẩu được băm bằng `Hash::make` và lưu ở cột `password_hash` thay vì lưu bản rõ. Các trang web sử dụng phiên Laravel kèm bảo vệ CSRF và không lưu bộ nhớ đệm cho trang đã đăng nhập qua middleware `NoStoreAuthenticatedPages`; các yêu cầu API hỗ trợ cả phiên cùng miền (`statefulApi`) và Bearer token của Laravel Sanctum với thời hạn mặc định 7 ngày (`SANCTUM_TOKEN_EXPIRATION_MINUTES`). Mọi tuyến được bảo vệ đều đi qua chuỗi middleware `auth` / `auth:sanctum`, `active` (`EnsureUserIsActive` kiểm tra trạng thái tài khoản và tình trạng duyệt hồ sơ gia sư trên từng yêu cầu) và `role:<vai trò>` (`RoleMiddleware`). Nhóm tuyến đăng nhập, đăng ký, quên mật khẩu chịu giới hạn tần suất `throttle:auth`; cập nhật vị trí gia sư chịu giới hạn `throttle:location`. Tệp giấy tờ gia sư và tài liệu khóa học lưu tại đĩa riêng tư `local`, chỉ truy cập qua đường dẫn có chữ ký số (`signed`) hết hạn sau 30 phút. Khóa API của Gemini được truyền qua HTTP header `x-goog-api-key` và che khỏi thông điệp log khi có lỗi kết nối.
2. Tính nhất quán dữ liệu và xử lý đồng thời: Các thao tác có nguy cơ tranh chấp dữ liệu đều được bọc trong `DB::transaction` kết hợp khóa bi quan ở mức bản ghi (`lockForUpdate`). Cụ thể gồm: kiểm tra sĩ số và tạo đơn đăng ký khóa học (`EnrollmentService::enroll`), xác nhận hoặc từ chối đơn (`confirm`, `reject`), duyệt hoặc từ chối hồ sơ gia sư và khóa học, tạo buổi học mới theo số thứ tự `session_no`, mở và chốt kết thúc buổi live (`LiveSessionService::start`, `end`), lưu đánh giá và tính lại tổng sao (`RatingService::addRating`), khóa hoặc mở khóa tài khoản (`UserSuspensionService`). Thao tác tạo khóa học kèm tải tệp một bước sử dụng thêm khóa nguyên tử `Cache::lock` theo từng người dùng trong 20 giây để chặn bấm gửi trùng lặp, đồng thời xóa tệp đã ghi trên đĩa nếu giao dịch cơ sở dữ liệu hoàn tác.
3. Xử lý bất đồng bộ và tác vụ định kỳ: Các lệnh gọi dịch vụ ngoài có độ trễ cao (LiveKit Twirp API, xóa tệp ghi hình trên S3, gửi email SMTP) đều đặt ngoài phạm vi giao dịch cơ sở dữ liệu hoặc dùng `DB::afterCommit` để tránh giữ khóa bảng quá lâu. Quá trình gọi Gemini OCR ảnh chứng chỉ thực thi qua `dispatch(...)->afterResponse()` để không làm chậm phản hồi HTTP của người dùng. Các lệnh định kỳ trong `routes/console.php` gắn cờ `withoutOverlapping` kèm thời gian hết hạn khóa và `onOneServer` để tránh chạy chồng lấn.
4. Khả năng cấu hình động và bảo trì: Năm tham số nghiệp vụ cốt lõi được lưu trong bảng `system_configs` thay vì ghi cứng trong mã nguồn, gồm `abandon_threshold` (mặc định 3 buổi bỏ lỡ), `min_session_minutes` (mặc định 120 phút), `suspension_min_days` (30 ngày), `suspension_max_days` (90 ngày) và `material_access_grace_months` (2 tháng). Toàn bộ thực thể nghiệp vụ chính dùng khóa chính UUID (`char(36)`) kết hợp kiểm tra định dạng UUID ngay ở tầng định tuyến (`Route::pattern`).

---

## 2.2. Phân tích Use Case

### 2.2.1. Danh sách tổng hợp Use Case

Hệ thống được phân tích thành 20 Use Case cốt lõi bao phủ các luồng nghiệp vụ từ đăng ký tài khoản, xét duyệt hồ sơ và khóa học, tìm kiếm gia sư, ghi danh, tổ chức buổi học trực tuyến đến đánh giá và giám sát hệ thống. Danh sách đầy đủ 20 Use Case khớp với bộ sơ đồ đã thiết kế được trình bày trong Bảng 2.3.

*Bảng 2.3. Danh sách tổng hợp 20 Use Case của hệ thống GiaSuWeb*

| STT | Mã UC | Tên Use Case | Tác nhân chính | Mô tả ngắn gọn |
| :--- | :--- | :--- | :--- | :--- |
| 1 | UC-01 | Đăng ký tài khoản học sinh | Khách | Tạo tài khoản học viên mới bằng email chưa đăng ký; khi thành công hệ thống tự động đăng nhập. |
| 2 | UC-02 | Nộp hồ sơ đăng ký gia sư | Khách | Gửi thông tin tài khoản, mô tả chuyên môn, kinh nghiệm, ảnh CV và tùy chọn đính kèm chứng chỉ; hồ sơ chuyển sang trạng thái chờ quản trị viên duyệt. |
| 3 | UC-03 | Đăng nhập | Người có tài khoản | Xác thực bằng email và mật khẩu để truy cập phân hệ đúng vai trò; gia sư chỉ đăng nhập được khi hồ sơ đã được duyệt. |
| 4 | UC-04 | Xét duyệt hồ sơ gia sư | Quản trị viên | Xem thông tin và giấy tờ ứng viên (bao gồm `«include»` Xem hồ sơ ứng viên), sau đó chấp nhận hoặc từ chối kèm lý do bắt buộc. |
| 5 | UC-05 | Quản lý hồ sơ giảng dạy | Gia sư | Cập nhật thông tin giới thiệu, kinh nghiệm, môn dạy, giấy tờ và vị trí giảng dạy hiển thị trên bản đồ. |
| 6 | UC-06 | Tìm gia sư phù hợp | Khách, Học sinh | Tìm kiếm và lọc gia sư theo môn dạy, điểm sao, trạng thái trực tuyến và mở rộng xem vị trí gia sư trên bản đồ (`«extend»`). |
| 7 | UC-07 | Tra cứu khóa học công khai | Khách, Học sinh | Xem danh sách các khóa học đã được công khai, lọc theo môn hoặc gia sư và mở rộng xem chi tiết khóa học (`«extend»`). |
| 8 | UC-08 | Soạn khóa học | Gia sư | Tạo khóa học mới ở trạng thái bản nháp hoặc chỉnh sửa thông tin, lịch buổi học và tài liệu của khóa. |
| 9 | UC-09 | Gửi khóa học chờ duyệt | Gia sư | Chuyển khóa học hợp lệ sang trạng thái chờ quản trị viên xét duyệt; cho phép chỉnh sửa và gửi lại nếu bị từ chối. |
| 10 | UC-10 | Xét duyệt khóa học | Quản trị viên | Xem nội dung khóa chờ duyệt (`«include»`), sau đó duyệt để công khai khóa học hoặc từ chối kèm lý do. |
| 11 | UC-11 | Đăng ký khóa học | Học sinh | Gửi yêu cầu ghi danh vào khóa học đã công khai, chưa bắt đầu và còn chỗ; đơn được chuyển sang trạng thái chờ gia sư xác nhận. |
| 12 | UC-12 | Xử lý đơn đăng ký học | Gia sư | Xem danh sách yêu cầu ghi danh (`«include»`), sau đó xác nhận hoặc từ chối đơn đăng ký của học viên. |
| 13 | UC-13 | Theo dõi đăng ký và khóa đã ghi danh | Học sinh | Theo dõi trạng thái các đơn đăng ký và mở rộng xem chi tiết lịch buổi học của khóa đã được ghi danh (`«extend»`). |
| 14 | UC-14 | Chuẩn bị buổi học và tài liệu | Gia sư | Thêm buổi học mới, chỉnh sửa buổi chưa chốt, đăng tải hoặc xóa tài liệu và video của khóa học. |
| 15 | UC-15 | Tra cứu lịch cá nhân | Học sinh, Gia sư | Học viên xem thời khóa biểu học theo tuần; gia sư xem lịch dạy các khóa đang mở mà mình phụ trách. |
| 16 | UC-16 | Điều hành buổi dạy trực tuyến | Gia sư | Mở và kết thúc phòng học trực tuyến LiveKit, quản lý tài liệu trong buổi dạy và mở rộng chia sẻ màn hình (`«extend»`). |
| 17 | UC-17 | Tham gia buổi học trực tuyến | Học sinh | Vào phòng học trực tuyến đang mở khi có ghi danh đã xác nhận và mở rộng trao đổi trong phòng học (`«extend»`). |
| 18 | UC-18 | Xem lại học liệu của khóa | Học sinh | Học viên đã ghi danh hợp lệ truy cập tài liệu, video khóa học hoặc bản ghi buổi live đã sẵn sàng. |
| 19 | UC-19 | Đánh giá gia sư sau buổi học | Học sinh | Chấm từ 1 đến 5 sao cho buổi học đã hoàn tất và chưa đánh giá, mở rộng viết nhận xét (`«extend»`). |
| 20 | UC-20 | Theo dõi hoạt động hệ thống | Quản trị viên | Xem các chỉ số thống kê tổng quan, bảng xếp hạng và tình hình học viên theo học cũng như các khóa nghỉ ngang. |

### 2.2.2. Sơ đồ Use Case theo phân hệ

20 Use Case được tổ chức thành 5 nhóm chức năng tương ứng với các phân hệ nghiệp vụ chính của website: (1) Xác thực và quản lý hồ sơ gia sư, (2) Tìm kiếm gia sư và tra cứu khóa học công khai, (3) Quản lý và phê duyệt khóa học, (4) Đăng ký học và quản lý lịch, học liệu, và (5) Tổ chức buổi học trực tuyến, đánh giá và giám sát hệ thống.

#### Nhóm 1: Xác thực và quản lý hồ sơ gia sư (UC-01 đến UC-05)

Nhóm này mô tả các ca sử dụng liên quan đến quá trình tạo tài khoản học viên, nộp hồ sơ ứng tuyển gia sư kèm chứng chỉ, đăng nhập hệ thống, quy trình kiểm duyệt hồ sơ của quản trị viên và cập nhật hồ sơ giảng dạy của gia sư sau khi được duyệt.

> [Chèn Hình 2.1: UC-01 – Đăng ký tài khoản học sinh (File: UC-01_Đăng_ký_tài_khoản_học_sinh.drawio)]

Khách nhập thông tin cá nhân và email chưa tồn tại trong hệ thống để tạo tài khoản với vai trò học viên. Sau khi lưu tài khoản thành công, phiên đăng nhập được khởi tạo ngay và người dùng được chuyển đến trang chủ học viên.

> [Chèn Hình 2.2: UC-02 – Nộp hồ sơ đăng ký gia sư (File: UC-02_Nộp_hồ_sơ_gia_sư.drawio)]

Khách khai báo thông tin tài khoản, giới thiệu chuyên môn, kinh nghiệm và bắt buộc tải lên ảnh CV; thao tác đính kèm ảnh chứng chỉ được mô hình hóa bằng quan hệ `«extend»` vì mang tính tùy chọn. Toàn bộ hồ sơ được tạo ở trạng thái chờ quản trị viên xét duyệt.

> [Chèn Hình 2.3: UC-03 – Đăng nhập (File: UC-03_Đăng_nhập.drawio)]

Người có tài khoản thực hiện đăng nhập bằng email và mật khẩu. Hệ thống kiểm tra trạng thái tài khoản (không bị tạm khóa hay cấm) và kiểm tra điều kiện hồ sơ gia sư phải ở trạng thái đã duyệt trước khi cấp phiên truy cập.

> [Chèn Hình 2.4: UC-04 – Xét duyệt hồ sơ gia sư (File: UC-04_Duyệt_hồ_sơ_gia_sư.drawio)]

Quản trị viên bắt buộc xem thông tin và giấy tờ của ứng viên (quan hệ `«include»` với ca sử dụng Xem hồ sơ ứng viên) trước khi quyết định chấp nhận hoặc từ chối kèm lý do. Kết quả duyệt được thông báo trên website và gửi qua email cho gia sư.

> [Chèn Hình 2.5: UC-05 – Quản lý hồ sơ giảng dạy (File: UC-05_Quản_lý_hồ_sơ_giảng_dạy.drawio)]

Gia sư đã được duyệt có thể cập nhật mô tả bản thân, môn dạy, kinh nghiệm, tải bổ sung chứng chỉ và cập nhật tọa độ cùng trạng thái trực tuyến để hiển thị trên bản đồ tìm kiếm.

#### Nhóm 2: Tìm kiếm gia sư và tra cứu khóa học công khai (UC-06, UC-07)

Nhóm này phục vụ cả Khách và Học viên trong giai đoạn tìm hiểu thông tin gia sư và lựa chọn khóa học phù hợp trước khi thực hiện ghi danh.

> [Chèn Hình 2.6: UC-06 – Tìm gia sư phù hợp (File: UC-06_Tìm_gia_sư.drawio)]

Khách và Học viên tìm kiếm gia sư theo môn dạy, điểm đánh giá và xem thông tin hồ sơ công khai. Việc lọc và xem vị trí gia sư theo bán kính trên bản đồ Leaflet là hành vi mở rộng (`«extend»`) của ca sử dụng tìm kiếm.

> [Chèn Hình 2.7: UC-07 – Tra cứu khóa học công khai (File: UC-07_Tra_cứu_khóa_học_công_khai.drawio)]

Hệ thống chỉ hiển thị các khóa học có trạng thái đã xuất bản thuộc về gia sư đang hoạt động. Người dùng có thể mở rộng (`«extend»`) sang xem chi tiết lịch học dự kiến, sĩ số còn trống và danh mục học liệu của từng khóa.

#### Nhóm 3: Soạn thảo và phê duyệt khóa học (UC-08 đến UC-10)

Nhóm này thể hiện vòng đời kiểm duyệt nội dung khóa học trước khi công khai đến học viên, tách bạch quyền soạn thảo của gia sư và quyền phê duyệt của quản trị viên.

> [Chèn Hình 2.8: UC-08 – Soạn khóa học (File: UC-08_Soạn_khóa_học.drawio)]

Gia sư đủ điều kiện giảng dạy tạo khóa học mới kèm số buổi live, lịch dự kiến, sĩ số tối đa và tài liệu đính kèm, hoặc chỉnh sửa khóa học khi khóa không ở trạng thái chờ duyệt.

> [Chèn Hình 2.9: UC-09 – Gửi khóa học chờ duyệt (File: UC-09_Gửi_khóa_học_chờ_duyệt.drawio)]

Gia sư gửi khóa học ở trạng thái bản nháp sang trạng thái chờ quản trị viên xét duyệt sau khi kiểm tra buổi học đầu tiên chưa quá thời điểm hiện tại. Nếu khóa bị từ chối, gia sư có thể chỉnh sửa và gửi duyệt lại.

> [Chèn Hình 2.10: UC-10 – Xét duyệt khóa học (File: UC-10_Duyệt_khóa_học.drawio)]

Quản trị viên xem chi tiết nội dung, lịch học và thông tin gia sư của khóa chờ duyệt (`«include»`) rồi duyệt để công khai khóa học hoặc từ chối kèm lý do bắt buộc.

#### Nhóm 4: Đăng ký học, quản lý lịch và học liệu (UC-11 đến UC-15)

Nhóm này bao gồm luồng ghi danh hai bước giữa học viên và gia sư, theo dõi tiến độ đăng ký, chuẩn bị buổi học cùng tài liệu và tra cứu thời khóa biểu cá nhân.

> [Chèn Hình 2.11: UC-11 – Đăng ký khóa học (File: UC-11_Đăng_ký_khóa_học.drawio)]

Học viên gửi yêu cầu đăng ký vào khóa học đã xuất bản, chưa bắt đầu và còn chỗ trống. Đơn đăng ký mới được tạo ở trạng thái chờ gia sư xác nhận và giữ một suất trong tổng sĩ số của khóa.

> [Chèn Hình 2.12: UC-12 – Xử lý đơn đăng ký học (File: UC-12_Xử_lý_đơn_đăng_ký_học.drawio)]

Gia sư xem danh sách các yêu cầu ghi danh (`«include»`) thuộc khóa mình phụ trách, sau đó xác nhận để chuyển đơn sang trạng thái đang học hoặc từ chối yêu cầu.

> [Chèn Hình 2.13: UC-13 – Theo dõi đăng ký và khóa đã ghi danh (File: UC-13_Theo_dõi_đăng_ký_và_khóa_đã_ghi_danh.drawio)]

Học viên theo dõi trạng thái xử lý từng đơn đăng ký và mở rộng (`«extend»`) xem chi tiết khóa đã ghi danh gồm danh sách buổi học, tiến độ hoàn thành và trạng thái đánh giá.

> [Chèn Hình 2.14: UC-14 – Chuẩn bị buổi học và tài liệu (File: UC-14_Chuẩn_bị_buổi_học_và_tài_liệu.drawio)]

Gia sư thêm buổi học bổ sung (giới hạn tối đa 100 buổi/khóa), điều chỉnh tiêu đề hoặc thời gian cho buổi ở trạng thái `scheduled`, đồng thời tải lên hoặc gỡ tài liệu và video cấp khóa học.

> [Chèn Hình 2.15: UC-15 – Tra cứu lịch cá nhân (File: UC-15_Xem_lịch_học_và_lịch_dạy.drawio)]

Học viên tra cứu thời khóa biểu các buổi học theo từng tuần, trong khi gia sư tra cứu lịch dạy theo tháng và danh sách các buổi sắp diễn ra thuộc các khóa đang mở.

#### Nhóm 5: Dạy học trực tuyến, xem lại học liệu, đánh giá và giám sát (UC-16 đến UC-20)

Nhóm cuối cùng tập trung vào hoạt động cốt lõi trong phòng học trực tuyến LiveKit, khai thác học liệu sau buổi học, đánh giá chất lượng giảng dạy và theo dõi vận hành toàn hệ thống.

> [Chèn Hình 2.16: UC-16 – Điều hành buổi dạy trực tuyến (File: UC-16_Điều_hành_buổi_dạy_trực_tuyến.drawio)]

Gia sư mở phòng học trực tuyến trên LiveKit trong khung giờ hợp lệ, thực hiện giảng dạy, bổ sung hoặc xóa tài liệu của buổi học, mở rộng chia sẻ màn hình (`«extend»`) và kết thúc buổi để hệ thống chốt trạng thái.

> [Chèn Hình 2.17: UC-17 – Tham gia buổi học trực tuyến (File: UC-17_Tham_gia_và_tương_tác_trong_buổi_học.drawio)]

Học viên có ghi danh ở trạng thái `active` nhận token LiveKit để tham gia phòng học khi phòng đang mở, kèm hành vi mở rộng (`«extend»`) là trao đổi trực tiếp trong phòng học.

> [Chèn Hình 2.18: UC-18 – Xem lại học liệu của khóa (File: UC-18_Xem_lại_học_liệu.drawio)]

Học viên thuộc diện được phép xem tài liệu (đang học, đã hoàn thành hoặc còn trong thời gian ân hạn sau khi khóa nghỉ ngang) truy cập tài liệu khóa học qua liên kết ký sẵn, tài liệu buổi học và bản ghi buổi live khi đã xử lý xong.

> [Chèn Hình 2.19: UC-19 – Đánh giá gia sư sau buổi học (File: UC-19_Đánh_giá_gia_sư_sau_buổi_học.drawio)]

Học viên chấm điểm từ 1 đến 5 sao cho từng buổi học đã hoàn tất mà mình chưa đánh giá, có thể mở rộng viết nhận xét chi tiết (`«extend»`). Hệ thống cập nhật ngay tổng số sao và điểm trung bình của gia sư.

> [Chèn Hình 2.20: UC-20 – Theo dõi hoạt động hệ thống (File: UC-20_Giám_sát_và_thống_kê.drawio)]

Quản trị viên theo dõi các số liệu tổng hợp về tài khoản, số người đang trực tuyến, khóa học, hồ sơ chờ duyệt, bảng xếp hạng cũng như danh sách các khóa học và ghi danh bị đánh dấu nghỉ ngang.

### 2.2.3. Đặc tả chi tiết các Use Case cốt lõi

Theo quy chuẩn trình bày trong tài liệu môn Phân tích và Thiết kế Hệ thống (Chương 4 – Requirements Modeling), mỗi đặc tả Use Case gồm phần thông tin định danh (tên Use Case, tác nhân, mục tiêu, tiền điều kiện, hậu điều kiện, mô tả tóm tắt) và phần kịch bản tương tác chia thành hai luồng: luồng tương tác chính (Main interactions) và luồng ngoại lệ (Exceptional interactions) theo cặp cột hành động của tác nhân và xử lý của hệ thống. Dưới đây là đặc tả chi tiết của 8 quy trình nghiệp vụ cốt lõi trong mã nguồn hệ thống.

#### 1) Đặc tả UC-02: Nộp hồ sơ đăng ký gia sư

*Bảng 2.4. Đặc tả chi tiết UC-02 – Nộp hồ sơ đăng ký gia sư*

| Thành phần | Nội dung |
| :--- | :--- |
| **Mã và tên Use Case** | UC-02 – Nộp hồ sơ đăng ký gia sư |
| **Tác nhân (Actors)** | Khách (chính), Dịch vụ Gemini API (phụ) |
| **Mục tiêu (Objective)** | Tạo tài khoản gia sư kèm hồ sơ chuyên môn, ảnh CV và ảnh chứng chỉ ở trạng thái chờ quản trị viên xét duyệt; kích hoạt trích xuất OCR gợi ý cho chứng chỉ. |
| **Tiền điều kiện (Pre-conditions)** | Người dùng chưa đăng nhập (`guest`); email đăng ký chưa tồn tại trong bảng `users`; người dùng có sẵn ảnh CV định dạng JPG, PNG hoặc WebP (tối đa 5 MB). |
| **Hậu điều kiện (Post-conditions)** | Bản ghi mới được tạo trong `users` (`role = teacher`, `status = active`), `teacher_profiles` (`review_status = pending`), `teacher_documents` (`type = cv` và các `certificate` với `review_status = pending`, `is_public = false`); thông báo gửi đến quản trị viên và gia sư; tác vụ OCR được lập lịch chạy sau khi trả phản hồi. |
| **Mô tả tóm tắt (Description)** | Khách điền thông tin tài khoản, giới thiệu bản thân, kinh nghiệm, môn dạy, đồng ý điều khoản và tải ảnh CV cùng tối đa 5 ảnh chứng chỉ. Hệ thống lưu dữ liệu trong một giao dịch nguyên tử, thông báo cho quản trị viên và chuyển người dùng về trang đăng nhập kèm thông báo chờ duyệt. |

*Luồng tương tác chính (Main interactions):*

| Bước | Hành động của tác nhân (Actions of actor) | Phản hồi / xử lý của hệ thống (Actions of system) |
| :--- | :--- | :--- |
| 1 | Khách truy cập trang đăng ký (`/register?role=teacher`) và chọn vai trò gia sư. | Hệ thống hiển thị biểu mẫu đăng ký gồm nhóm thông tin tài khoản, hồ sơ chuyên môn và ô tải ảnh CV, ảnh chứng chỉ. |
| 2 | Khách nhập họ tên, email, số điện thoại (tùy chọn), mật khẩu (tối thiểu 8 ký tự) và xác nhận mật khẩu, giới thiệu bản thân (50–1000 ký tự), kinh nghiệm (20–1000 ký tự), môn dạy, chọn ảnh CV và tối đa 5 ảnh chứng chỉ (nếu có), tích đồng ý điều khoản rồi gửi biểu mẫu (`POST /register`). | Hệ thống kiểm tra hợp lệ dữ liệu đầu vào, bao gồm kiểm tra định dạng và MIME thật của từng tệp ảnh (`image/jpeg`, `image/png`, `image/webp`, tối đa 5 MB/ảnh) và tính duy nhất của email. |
| 3 | | Trong một `DB::transaction`, hệ thống tạo bản ghi `users` (băm mật khẩu lưu vào `password_hash`), tạo `teacher_profiles` với `review_status = pending`, lưu tệp CV và chứng chỉ vào đĩa riêng tư `local` (`storage/app/private/teacher-documents/{profile_id}`) và tạo các bản ghi tương ứng trong `teacher_documents`. |
| 4 | | Hệ thống gửi thông báo `admin.teacher_pending` tới toàn bộ tài khoản `admin` và thông báo `teacher.profile_submitted` cho chính gia sư. |
| 5 | | Nếu biến cấu hình `GEMINI_API_KEY` được thiết lập, hệ thống đưa tác vụ gọi `GeminiOcrService::extractCertificateInfo` cho từng bản ghi chứng chỉ vào hàng đợi hậu xử lý (`dispatch(...)->afterResponse()`). |
| 6 | | Hệ thống trả phản hồi thành công (không đăng nhập tự động), chuyển hướng về `/login` kèm thông báo hồ sơ đang chờ quản trị viên xem xét. |
| 7 | | Sau khi phản hồi HTTP đã gửi về trình duyệt, tác vụ hậu xử lý gửi ảnh chứng chỉ dạng base64 đến Gemini API để nhận chuỗi JSON `{"topic", "score", "issuer", "issued_year"}` và cập nhật vào cột `teacher_documents.ocr_text`. |

*Luồng ngoại lệ (Exceptional interactions):*

| Bước phát sinh | Hành động của tác nhân | Xử lý của hệ thống |
| :--- | :--- | :--- |
| 2 | Email đã tồn tại, mật khẩu dưới 8 ký tự, mô tả dưới ngưỡng tối thiểu, thiếu ảnh CV, vượt quá 5 ảnh chứng chỉ hoặc ảnh sai MIME / vượt 5 MB. | Hệ thống từ chối yêu cầu, trả lỗi xác thực (HTTP 422 hoặc quay lại biểu mẫu kèm thông báo lỗi theo từng trường). |
| 2 | Khách gửi yêu cầu quá giới hạn tần suất `throttle:auth`. | Hệ thống chặn tạm thời và trả mã lỗi HTTP 429. |
| 3 | Quá trình lưu tệp lên đĩa hoặc ghi vào cơ sở dữ liệu phát sinh lỗi. | Giao dịch cơ sở dữ liệu tự động hoàn tác (rollback); hệ thống xóa toàn bộ các tệp đã ghi vào mảng `$storedFiles` trên đĩa `local` để không để lại tệp mồ côi. |
| 7 | Chưa cấu hình `GEMINI_API_KEY`, Gemini API lỗi kết nối, hết thời gian chờ (25 giây) hoặc trả dữ liệu không phải JSON hợp lệ. | Hệ thống ghi cảnh báo/lỗi vào log (che khóa API), giữ nguyên `ocr_text = null` và không làm gián đoạn quá trình đăng ký hồ sơ. |

---

#### 2) Đặc tả UC-04: Xét duyệt hồ sơ gia sư và chứng chỉ

*Bảng 2.5. Đặc tả chi tiết UC-04 – Xét duyệt hồ sơ gia sư và chứng chỉ*

| Thành phần | Nội dung |
| :--- | :--- |
| **Mã và tên Use Case** | UC-04 – Xét duyệt hồ sơ gia sư (kèm luồng duyệt chứng chỉ) |
| **Tác nhân (Actors)** | Quản trị viên (chính), Dịch vụ SMTP (phụ) |
| **Mục tiêu (Objective)** | Xác minh năng lực ứng viên gia sư dựa trên hồ sơ, ảnh CV, ảnh chứng chỉ và gợi ý OCR; quyết định duyệt hoặc từ chối hồ sơ và từng chứng chỉ. |
| **Tiền điều kiện (Pre-conditions)** | Quản trị viên đã đăng nhập với vai trò `admin` và tài khoản đang `active`; tồn tại hồ sơ gia sư hoặc chứng chỉ đang ở trạng thái cần xét duyệt. |
| **Hậu điều kiện (Post-conditions)** | Trạng thái `teacher_profiles.review_status` cập nhật thành `approved` hoặc `rejected` (kèm `review_note`); với chứng chỉ, `teacher_documents.review_status` cập nhật thành `approved` (kèm `display_text`, `is_public = true`) hoặc `rejected` (`is_public = false`); thông báo trong hệ thống và email (đối với hồ sơ) được gửi tới gia sư. |
| **Mô tả tóm tắt (Description)** | Quản trị viên xem danh sách hồ sơ chờ duyệt, mở ảnh giấy tờ qua đường dẫn ký sẵn và đối chiếu gợi ý OCR. Quản trị viên duyệt hoặc từ chối hồ sơ gia sư (từ chối bắt buộc nhập lý do 10–1000 ký tự) và xét duyệt riêng từng chứng chỉ để hiển thị dòng tóm tắt công khai. |

*Luồng tương tác chính (Main interactions):*

| Bước | Hành động của tác nhân (Actions of actor) | Phản hồi / xử lý của hệ thống (Actions of system) |
| :--- | :--- | :--- |
| 1 | Quản trị viên mở trang Xét duyệt (`/admin/approvals`) và lọc danh sách hồ sơ gia sư theo trạng thái `pending`. | Hệ thống gọi `GET /api/admin/teacher-approvals?status=pending`, trả danh sách phân trang gồm thông tin cá nhân (`email`, `phone`, `birth_year`), hồ sơ chuyên môn và danh sách giấy tờ kèm URL ký sẵn (hiệu lực 30 phút) cùng `ocr_text`. |
| 2 | Quản trị viên xem ảnh CV, ảnh chứng chỉ gốc và đọc gợi ý trích xuất OCR (`topic`, `score`, `issuer`, `issued_year`) của từng chứng chỉ. | Hệ thống phục vụ ảnh giấy tờ thông qua route có chữ ký `GET /api/teacher-documents/{document}/file`. |
| 3a | Trường hợp duyệt hồ sơ: Quản trị viên chọn "Duyệt hồ sơ" (`POST /api/admin/teacher-approvals/{teacher}/approve`). | Trong `DB::transaction`, hệ thống khóa bản ghi `teacher_profiles` bằng `lockForUpdate()`, kiểm tra trạng thái chưa phải `approved`, cập nhật `review_status = approved` và `review_note = null`. |
| 4a | | Hệ thống tạo thông báo `teacher.profile_approved` và gọi `TeacherApprovalMailer::sendApproved` để gửi email `TeacherApprovedMail` cho gia sư. |
| 3b | Trường hợp từ chối hồ sơ: Quản trị viên nhập lý do từ chối (10–1000 ký tự) và xác nhận (`POST /api/admin/teacher-approvals/{teacher}/reject`). | Hệ thống kiểm tra độ dài chuỗi lý do sau khi loại khoảng trắng đầu cuối (`>= 10` ký tự); khóa bản ghi bằng `lockForUpdate()`, kiểm tra chưa phải `rejected`, cập nhật `review_status = rejected` và lưu `review_note`. |
| 4b | | Hệ thống tạo thông báo `teacher.profile_rejected` và gọi `TeacherApprovalMailer::sendRejected` gửi email `TeacherRejectedMail` kèm lý do. |
| 5 | Trường hợp xét duyệt chứng chỉ riêng: Quản trị viên nhập chuỗi hiển thị công khai `display_text` (ví dụ "IELTS 7.5") rồi duyệt (`POST /api/admin/teacher-documents/{document}/approve`), hoặc từ chối kèm ghi chú tùy chọn (`.../reject`). | Hệ thống kiểm tra `document.type === 'certificate'`. Nếu duyệt: cập nhật `display_text`, `is_public = true`, `review_status = approved` và gửi thông báo `teacher.certificate_approved`. Nếu từ chối: đặt `is_public = false`, `display_text = null`, `review_status = rejected` và gửi thông báo `teacher.certificate_rejected`. |

*Luồng ngoại lệ (Exceptional interactions):*

| Bước phát sinh | Hành động của tác nhân | Xử lý của hệ thống |
| :--- | :--- | :--- |
| 3a, 3b | Hai quản trị viên thao tác đồng thời hoặc hồ sơ đã được duyệt/từ chối trước đó. | Khóa `lockForUpdate()` đảm bảo yêu cầu đến sau nhận HTTP 409 ("Hồ sơ đã được duyệt" hoặc "Hồ sơ đã bị từ chối trước đó"), tránh gửi trùng email. |
| 3b | Lý do từ chối hồ sơ để trống, toàn khoảng trắng hoặc ít hơn 10 ký tự. | Hệ thống từ chối và trả lỗi xác thực HTTP 422. |
| 5 | Quản trị viên gửi lệnh duyệt chứng chỉ cho tệp có `type` không phải `certificate` (như `cv`, `id_card`, `degree`) hoặc thiếu `display_text`. | Hệ thống chặn và trả HTTP 422 ("Chỉ chứng chỉ mới có luồng duyệt riêng"). |
| 4a, 4b | Máy chủ SMTP gặp lỗi khi gửi email thông báo. | `TeacherApprovalMailer` bắt ngoại lệ, ghi log loại lỗi kèm `teacher_profile_id` và không làm hoàn tác kết quả xét duyệt đã lưu. |

---

#### 3) Đặc tả UC-08, UC-09 và UC-10: Tạo, gửi duyệt và duyệt khóa học

*Bảng 2.6. Đặc tả chi tiết luồng tạo, gửi duyệt và duyệt khóa học (UC-08, UC-09, UC-10)*

| Thành phần | Nội dung |
| :--- | :--- |
| **Mã và tên Use Case** | UC-08 (Soạn khóa học), UC-09 (Gửi khóa học chờ duyệt), UC-10 (Xét duyệt khóa học) |
| **Tác nhân (Actors)** | Gia sư (UC-08, UC-09), Quản trị viên (UC-10), Dịch vụ SMTP (phụ) |
| **Mục tiêu (Objective)** | Cho phép gia sư soạn khóa học kèm lịch buổi live và tài liệu, gửi chờ kiểm duyệt; cho phép quản trị viên xét duyệt công khai hoặc từ chối kèm lý do. |
| **Tiền điều kiện (Pre-conditions)** | Gia sư đã đăng nhập, tài khoản `active` và hồ sơ `approved` (`canTeach() = true`). Quản trị viên đã đăng nhập với vai trò `admin`. |
| **Hậu điều kiện (Post-conditions)** | Khóa học chuyển qua các trạng thái `draft/none` -> `draft/pending` -> `published/approved` (công khai) hoặc `draft/rejected` (kèm `rejection_reason`, thông báo và email). Các bản ghi `course_sessions` và `course_materials` được lưu nhất quán. |
| **Mô tả tóm tắt (Description)** | Gia sư tạo khóa học mới (có thể gửi duyệt ngay trong một thao tác nguyên tử hoặc lưu bản nháp rồi gửi duyệt sau). Quản trị viên kiểm tra nội dung khóa chờ duyệt, sau đó phê duyệt để xuất bản công khai hoặc từ chối kèm lý do tối thiểu 5 ký tự. |

*Luồng tương tác chính (Main interactions):*

| Bước | Hành động của tác nhân (Actions of actor) | Phản hồi / xử lý của hệ thống (Actions of system) |
| :--- | :--- | :--- |
| 1 | Gia sư mở chức năng tạo khóa học và nhập môn học (`subject`), mô tả, số buổi live (`1..100`), sĩ số tối đa (tùy chọn), lịch các buổi (`sessions[]` hoặc `first_session_at`), tệp tài liệu (tối đa 50 MB), tệp video (tối đa 1 GB) hoặc đường dẫn video, rồi gửi (`POST /api/courses`). | Hệ thống kiểm tra quyền `canTeach()`, kiểm tra dữ liệu đầu vào và lấy khóa nguyên tử `Cache::lock("course-create:{user_id}", 20)` để chống gửi trùng. |
| 2 | | Trong `DB::transaction`, hệ thống tạo bản ghi `courses` (`status = draft`), sinh đúng `num_live_sessions` bản ghi `course_sessions` theo thứ tự thời gian (`status = scheduled`), lưu tài liệu/video vào `course_materials` (đĩa `local`). Nếu gửi kèm `submit = 1`, hệ thống kiểm tra khóa chưa bắt đầu và đặt `approval_status = pending`, `submitted_at = now()`, sau đó gửi thông báo `admin.course_pending` đến quản trị viên. |
| 3 | Trường hợp lưu nháp trước: Gia sư bổ sung thông tin rồi bấm gửi duyệt (`POST /api/courses/{course}/publish`). | Hệ thống khóa bản ghi khóa học bằng `lockForUpdate()`, kiểm tra trạng thái là `draft`, chưa ở `pending`, buổi đầu tiên chưa qua giờ hiện tại, sau đó cập nhật `approval_status = pending`, `submitted_at = now()`, xóa thông tin duyệt cũ và thông báo cho quản trị viên. |
| 4 | Quản trị viên mở danh sách khóa học chờ duyệt (`GET /api/admin/courses?status=pending_approval`) và xem chi tiết khóa (`GET /api/admin/courses/{course}`). | Hệ thống trả danh sách phân trang cố định 10 khóa/trang cùng chi tiết gia sư, lịch buổi học và sĩ số. |
| 5a | Trường hợp duyệt khóa: Quản trị viên chọn "Duyệt" (`POST /api/admin/courses/{course}/approve`). | Trong `DB::transaction` với `lockForUpdate()`, hệ thống kiểm tra quản trị viên không tự duyệt khóa của mình, khóa đang ở `draft/pending`, gia sư vẫn đạt `canTeach()` và buổi đầu chưa qua giờ hẹn; cập nhật `status = published`, `approval_status = approved`, `reviewed_by`, `reviewed_at` và gửi thông báo `teacher.course_approved` cho gia sư. |
| 5b | Trường hợp từ chối khóa: Quản trị viên nhập lý do (5–1000 ký tự) và chọn "Từ chối" (`POST /api/admin/courses/{course}/reject`). | Trong `DB::transaction` với `lockForUpdate()`, hệ thống cập nhật `approval_status = rejected`, lưu `reviewed_by`, `reviewed_at`, `rejection_reason`; gửi thông báo `teacher.course_rejected` và gọi `TeacherApprovalMailer::sendCourseRejected` gửi email `CourseRejectedMail`. |

*Luồng ngoại lệ (Exceptional interactions):*

| Bước phát sinh | Hành động của tác nhân | Xử lý của hệ thống |
| :--- | :--- | :--- |
| 1 | Gia sư bấm nút gửi hai lần liên tiếp khi yêu cầu trước chưa xong. | `Cache::lock` từ chối yêu cầu thứ hai với HTTP 429. |
| 1, 2 | Số lượng phần tử `sessions[]` không khớp `num_live_sessions`, thời gian buổi học không ở tương lai, hoặc tệp vượt giới hạn dung lượng / sai định dạng. | Hệ thống trả HTTP 422; nếu lỗi xảy ra sau khi đã ghi tệp lên đĩa `local`, khối `catch` xóa toàn bộ tệp đã lưu và hoàn tác giao dịch. |
| 3 | Gia sư cố sửa khóa học đang ở trạng thái chờ duyệt (`draft/pending`) hoặc gửi duyệt khóa đã quá giờ buổi đầu. | Hệ thống trả HTTP 409. |
| 5a | Khóa đã được quản trị viên khác xử lý trước đó, tài khoản gia sư bị khóa trước khi duyệt, hoặc lịch buổi đầu tiên đã quá hạn. | Hệ thống trả HTTP 409 kèm thông báo cụ thể (yêu cầu từ chối để gia sư cập nhật lịch nếu buổi đầu đã qua). |
| 5b | Lý do từ chối ngắn hơn 5 ký tự hoặc quản trị viên cố xử lý khóa do chính mình tạo. | Hệ thống trả HTTP 422 (lỗi xác thực) hoặc HTTP 403 (không được tự xử lý khóa của mình). |

---

#### 4) Đặc tả UC-06 và UC-11: Tìm kiếm gia sư trên bản đồ và đăng ký khóa học

*Bảng 2.7. Đặc tả chi tiết luồng tìm kiếm gia sư trên bản đồ và đăng ký khóa học (UC-06, UC-11)*

| Thành phần | Nội dung |
| :--- | :--- |
| **Mã và tên Use Case** | UC-06 (Tìm gia sư phù hợp) và UC-11 (Đăng ký khóa học) |
| **Tác nhân (Actors)** | Học viên (chính), Khách (chỉ thực hiện UC-06) |
| **Mục tiêu (Objective)** | Tìm kiếm gia sư theo môn dạy, tổng sao, trạng thái trực tuyến và khoảng cách địa lý trên bản đồ Leaflet; gửi đơn đăng ký vào khóa học phù hợp với cơ chế chống vượt sĩ số. |
| **Tiền điều kiện (Pre-conditions)** | Với UC-06: không yêu cầu đăng nhập. Với UC-11: học viên đã đăng nhập (`role = student`, `status = active`); khóa học ở trạng thái `published`, chưa bắt đầu, còn chỗ trống và thuộc gia sư đang đủ điều kiện dạy. |
| **Hậu điều kiện (Post-conditions)** | Một bản ghi mới được tạo trong bảng `enrollments` với `status = pending_confirmation`; thông báo `teacher.enrollment_pending` được gửi tới gia sư phụ trách khóa. |
| **Mô tả tóm tắt (Description)** | Người dùng lọc gia sư trên bản đồ Leaflet thông qua các tiêu chí môn học, số sao, trạng thái đang live và bán kính địa lý (tính bằng bounding box ở SQL và công thức Haversine ở PHP). Khi chọn được khóa học phù hợp, học viên gửi đơn đăng ký; hệ thống khóa bản ghi khóa học bằng `lockForUpdate()` để kiểm tra trùng lặp và sĩ số trước khi tạo đơn. |

*Luồng tương tác chính (Main interactions):*

| Bước | Hành động của tác nhân (Actions of actor) | Phản hồi / xử lý của hệ thống (Actions of system) |
| :--- | :--- | :--- |
| 1 | Học viên mở trang chủ hoặc trang danh mục gia sư có bản đồ Leaflet, nhập điều kiện lọc (môn học `subject`, số sao tối thiểu `min_rating`, đang phát trực tuyến `live_now`, tọa độ `lat`, `lng` và bán kính `radius_km`). | Hệ thống gọi `GET /api/teacher-locations` qua `TeacherMapService::locations()`. Dịch vụ lọc gia sư có `review_status = approved` và `users.status = active`, áp dụng hộp giới hạn tọa độ (bounding box) trong truy vấn SQL (giới hạn 1000 bản ghi), sau đó lọc chính xác theo khoảng cách Haversine `distanceKm <= radius_km` và trả về tối đa 500 vị trí kèm cờ `is_live`, `is_online_now` và danh sách khóa học đã xuất bản. |
| 2 | Học viên chọn một điểm đánh dấu (marker) gia sư trên bản đồ, xem hồ sơ công khai và chọn một khóa học để xem chi tiết. | Hệ thống trả chi tiết hồ sơ (`GET /api/teachers/{teacherProfile}` kèm chứng chỉ đã duyệt `display_text`) và thông tin khóa học (`GET /api/courses/{course}` kèm `seats_left`, danh sách buổi học dự kiến). |
| 3 | Học viên bấm nút "Đăng ký khóa học" (`POST /api/enrollments` với `course_id`). | `EnrollmentController::store` xác thực `course_id` dạng UUID tồn tại trong bảng `courses` và gọi `EnrollmentService::enroll()`. |
| 4 | | Trong `DB::transaction`, hệ thống khóa bản ghi khóa học bằng `Course::whereKey($course->id)->lockForUpdate()->firstOrFail()`. |
| 5 | | Hệ thống kiểm tra học viên chưa có đơn nào thuộc khóa này ở các trạng thái `pending_confirmation`, `active` hoặc `completed`, đồng thời kiểm tra `isOpenForEnrollment()` (`status === 'published'`, chưa bắt đầu, số chỗ đã giữ `seatsTaken() < max_students` nếu có giới hạn, và `teacher->canTeach()`). |
| 6 | | Hệ thống tạo bản ghi `enrollments` với `status = pending_confirmation`, gửi thông báo `teacher.enrollment_pending` cho gia sư và trả HTTP 201 kèm dữ liệu đơn đăng ký. |

*Luồng ngoại lệ (Exceptional interactions):*

| Bước phát sinh | Hành động của tác nhân | Xử lý của hệ thống |
| :--- | :--- | :--- |
| 3 | Khách (chưa đăng nhập) hoặc người dùng không phải vai trò `student` gửi yêu cầu đăng ký. | Middleware `auth:sanctum` / `role:student` chặn và trả HTTP 401 hoặc 403. |
| 5 | Học viên đã có đơn `pending_confirmation`, `active` hoặc `completed` cho cùng khóa học. | Hệ thống hoàn tác giao dịch và trả HTTP 409 ("Bạn đã đăng ký khóa học này"). |
| 5 | Khóa học đã đầy sĩ số (bao gồm cả trường hợp hai học viên cùng bấm đăng ký suất cuối cùng), khóa đã quá giờ buổi đầu tiên, chưa xuất bản hoặc gia sư vừa bị khóa tài khoản. | Khóa `lockForUpdate()` tuần tự hóa các giao dịch đồng thời; yêu cầu không thỏa mãn `isOpenForEnrollment()` nhận HTTP 409. |

---

#### 5) Đặc tả UC-12: Xử lý đơn đăng ký học

*Bảng 2.8. Đặc tả chi tiết UC-12 – Xử lý đơn đăng ký học*

| Thành phần | Nội dung |
| :--- | :--- |
| **Mã và tên Use Case** | UC-12 – Xử lý đơn đăng ký học |
| **Tác nhân (Actors)** | Gia sư (chính), Hệ thống / Scheduler (phụ – xử lý đơn quá hạn) |
| **Mục tiêu (Objective)** | Cho phép gia sư xem và quyết định xác nhận hoặc từ chối yêu cầu ghi danh của học viên trước khi khóa học bắt đầu. |
| **Tiền điều kiện (Pre-conditions)** | Gia sư đã đăng nhập (`role = teacher`, `status = active`, `review_status = approved`); đơn đăng ký thuộc khóa học do chính gia sư phụ trách và đang ở trạng thái `pending_confirmation`. |
| **Hậu điều kiện (Post-conditions)** | Đơn đăng ký chuyển sang trạng thái `active` (kèm `confirmed_at`) hoặc `rejected`; học viên nhận thông báo tương ứng trên website. |
| **Mô tả tóm tắt (Description)** | Gia sư xem danh sách đơn chờ xác nhận, chọn xác nhận để cấp quyền vào lớp và xem tài liệu cho học viên hoặc chọn từ chối để giải phóng suất học. Nếu khóa học đã bắt đầu mà đơn vẫn chờ, hệ thống chặn xác nhận và tác vụ định kỳ tự động chuyển đơn sang `rejected`. |

*Luồng tương tác chính (Main interactions):*

| Bước | Hành động của tác nhân (Actions of actor) | Phản hồi / xử lý của hệ thống (Actions of system) |
| :--- | :--- | :--- |
| 1 | Gia sư truy cập mục đơn chờ xác nhận (`/teacher/enrollments/pending`) hoặc trang chi tiết khóa học. | Hệ thống gọi `GET /api/enrollments/pending`, trả danh sách phân trang các đơn có `status = pending_confirmation` thuộc các khóa của gia sư kèm thông tin học viên. |
| 2a | Trường hợp xác nhận: Gia sư chọn "Xác nhận" (`POST /api/enrollments/{enrollment}/confirm`). | Hệ thống kiểm tra quyền sở hữu khóa học (`authorizeTeacher`). Trong `DB::transaction`, hệ thống khóa bản ghi `enrollments` bằng `lockForUpdate()`, kiểm tra trạng thái còn là `pending_confirmation` và kiểm tra `!$course->hasStarted()`. |
| 3a | | Hệ thống cập nhật `status = active` và `confirmed_at = now()`, gửi thông báo `student.enrollment_confirmed` tới học viên và trả JSON bản ghi đã cập nhật. |
| 2b | Trường hợp từ chối: Gia sư chọn "Từ chối" (`POST /api/enrollments/{enrollment}/reject`). | Hệ thống kiểm tra quyền sở hữu, khóa bản ghi `enrollments` bằng `lockForUpdate()`, kiểm tra trạng thái là `pending_confirmation`, cập nhật `status = rejected`. |
| 3b | | Hệ thống gửi thông báo `student.enrollment_rejected` tới học viên; suất sĩ số của khóa được giải phóng vì trạng thái `rejected` không nằm trong `Enrollment::SEAT_STATUSES`. |

*Luồng ngoại lệ (Exceptional interactions):*

| Bước phát sinh | Hành động của tác nhân | Xử lý của hệ thống |
| :--- | :--- | :--- |
| 2a, 2b | Gia sư cố xử lý đơn thuộc khóa học của gia sư khác. | Hệ thống chặn và trả HTTP 403 ("Không phải khóa học của bạn"). |
| 2a, 2b | Đơn đăng ký đã được xử lý trước đó (bấm đúp hoặc đã bị tác vụ định kỳ tự từ chối). | Khóa `lockForUpdate()` đảm bảo yêu cầu đến sau nhận HTTP 409 ("Yêu cầu đã được xử lý trước đó"). |
| 2a | Khóa học đã bắt đầu (buổi đầu đã đến giờ hoặc đã có buổi chuyển khỏi `scheduled`). | Hệ thống trả HTTP 409, yêu cầu gia sư từ chối đơn. Định kỳ mỗi 5 phút, lệnh `schedule:expire-stale-enrollments` cũng tự động gọi `rejectStalePending()` để chuyển các đơn tồn sang `rejected`. |

---

#### 6) Đặc tả UC-16 và UC-17: Điều hành và tham gia buổi học trực tuyến

*Bảng 2.9. Đặc tả chi tiết luồng điều hành và tham gia buổi học trực tuyến (UC-16, UC-17)*

| Thành phần | Nội dung |
| :--- | :--- |
| **Mã và tên Use Case** | UC-16 (Điều hành buổi dạy trực tuyến) và UC-17 (Tham gia buổi học trực tuyến) |
| **Tác nhân (Actors)** | Gia sư (UC-16), Học viên (UC-17), LiveKit Cloud & S3 (phụ), Hệ thống / Scheduler (phụ) |
| **Mục tiêu (Objective)** | Tổ chức lớp học trực tuyến hai chiều trên LiveKit, hỗ trợ ghi hình Egress, trao đổi tài liệu ngay trong buổi học và chốt trạng thái buổi học (`completed` hoặc `missed`) dựa trên thời lượng thực tế. |
| **Tiền điều kiện (Pre-conditions)** | Buổi học (`course_sessions`) đang ở trạng thái `scheduled`; cấu hình LiveKit hợp lệ. Gia sư là chủ khóa học và mở phòng trong khung giờ cho phép (từ trước giờ hẹn `open_before_minutes = 30` phút đến sau giờ hẹn `missed_buffer_minutes = 180` phút). Học viên có đơn ghi danh `active` thuộc khóa học và phòng live đang mở. |
| **Hậu điều kiện (Post-conditions)** | Bản ghi `live_sessions` được tạo khi bắt đầu và cập nhật `ended_at`, `recording_url` khi kết thúc; `course_sessions.duration_minutes` và `status` (`completed` hoặc `missed`) được chốt; nếu hết buổi thì khóa học đóng (`closed`), nếu vượt ngưỡng bỏ lỡ thì khóa chuyển sang nghỉ ngang (`abandoned_at`). |
| **Mô tả tóm tắt (Description)** | Gia sư bấm bắt đầu buổi học để khởi tạo phòng LiveKit, kích hoạt ghi hình Egress (nếu có cấu hình S3) và nhận JWT token hai chiều; học viên đang học nhận thông báo và lấy JWT token vào phòng. Khi kết thúc, hệ thống tính thời lượng thực tế so với `min_session_minutes` để chốt hoàn tất hoặc bỏ lỡ và xử lý vòng đời khóa học. |

*Luồng tương tác chính (Main interactions):*

| Bước | Hành động của tác nhân (Actions of actor) | Phản hồi / xử lý của hệ thống (Actions of system) |
| :--- | :--- | :--- |
| 1 | Gia sư mở trang phòng dạy trực tuyến và bấm "Bắt đầu buổi live" (`POST /api/course-sessions/{session}/start-live`). | Hệ thống kiểm tra quyền chủ khóa và cấu hình LiveKit. Trong `DB::transaction` với `lockForUpdate()` trên `course_sessions`, hệ thống kiểm tra `status === 'scheduled'`, kiểm tra khung thời gian mở phòng và tạo bản ghi `live_sessions` với `room_id` (UUID) và `started_at = now()`. |
| 2 | | Ngoài giao dịch DB, `LiveSessionService` gọi LiveKit Twirp API `CreateRoom` và (nếu đã cấu hình S3) gọi `StartRoomCompositeEgress` để lưu `egress_id`. |
| 3 | | `LiveKitService` ký JWT HS256 (hiệu lực 6 giờ, quyền `roomJoin`, `canPublish`, `canSubscribe`, `canPublishData`, `identity = email` của gia sư). Vì là lần tạo đầu tiên (`wasRecentlyCreated = true`), hệ thống gửi thông báo `student.live_started` cho mọi học viên `active` của khóa và trả `livekit_host`, `livekit_token` về trình duyệt. |
| 4 | Học viên bấm "Vào phòng học" (`POST /api/course-sessions/{session}/join`). | Hệ thống kiểm tra học viên có bản ghi `enrollments` trạng thái `active` cho khóa học và `liveSession->isOpen()` là đúng, sau đó ký JWT token hai chiều với `identity = email` của học viên và trả thông tin kết nối LiveKit. |
| 5 | Trong buổi học, gia sư chia sẻ màn hình, tải lên hoặc xóa tài liệu buổi học (`POST/DELETE /api/course-sessions/{session}/materials`); học viên xem, tải tài liệu và trao đổi âm thanh/hình ảnh/tin nhắn trong phòng LiveKit. | Hệ thống kiểm tra quyền sở hữu hoặc ghi danh `active` cho từng yêu cầu quản lý và tải tệp tài liệu buổi học. |
| 6 | Gia sư bấm "Kết thúc buổi live" (`POST /api/course-sessions/{session}/end-live`). | Trong `DB::transaction` với `lockForUpdate()` trên `live_sessions`, hệ thống ghi `ended_at` (chặn trần theo `auto_close_minutes = 300` phút), tính `duration_minutes` và cập nhật vào `course_sessions`. |
| 7 | | Ngoài giao dịch DB, hệ thống gọi `stopEgress` (nếu có `egress_id`), gọi `LiveSessionService::settle()` để đối chiếu `duration_minutes >= min_session_minutes` (mặc định 120 phút): đủ thời lượng thì gọi `completeSession` (`status = completed`), thiếu thì gọi `markMissed` (`status = missed`, tăng `missed_session_count` và kiểm tra vượt `abandon_threshold` để đóng khóa dạng nghỉ ngang). Cuối cùng hệ thống gọi `deleteRoom` trên LiveKit và lưu `recording_url` (hoặc nhận qua webhook `egress_ended` để thông báo `student.recording_ready`). |

*Luồng ngoại lệ (Exceptional interactions):*

| Bước phát sinh | Hành động của tác nhân | Xử lý của hệ thống |
| :--- | :--- | :--- |
| 1 | Gia sư mở phòng quá sớm (trước `open_before_minutes`), quá muộn (sau `missed_buffer_minutes`), hoặc buổi đã được xử lý. | Hệ thống trả HTTP 409 kèm thông báo khung giờ hợp lệ. |
| 1 | Gia sư bị rớt mạng và bấm "Bắt đầu" lại khi phiên live vẫn đang mở. | Hệ thống trả lại `live_sessions` hiện có (`wasRecentlyCreated = false`), cấp lại token kết nối và không gửi lặp thông báo cho học viên. |
| 4 | Học viên chưa có ghi danh `active` hoặc phòng live chưa mở / đã đóng. | Hệ thống trả HTTP 403 (sai quyền) hoặc HTTP 409 (phòng chưa mở hoặc đã kết thúc). |
| 6 | Gia sư quên kết thúc phòng học hoặc không mở phòng quá hạn `missed_buffer_minutes`. | Webhook `room_finished` của LiveKit hoặc tác vụ định kỳ `schedule:detect-missed-sessions` (mỗi 10 phút) tự động chốt phiên live quá hạn `auto_close_minutes` và đánh dấu buổi quá hạn chưa mở thành `missed`. |
| 7 | Khóa học kết thúc (hoàn tất toàn bộ buổi hoặc bị đánh dấu nghỉ ngang). | Hệ thống chuyển `courses.status = closed`, cập nhật trạng thái ghi danh (`completed` hoặc `abandoned` kèm ân hạn xem tài liệu `material_access_grace_months`) và lên lịch xóa tệp ghi hình trên S3 sau khi commit (`DB::afterCommit`). |

---

#### 7) Đặc tả UC-19: Đánh giá gia sư sau buổi học

*Bảng 2.10. Đặc tả chi tiết UC-19 – Đánh giá gia sư sau buổi học*

| Thành phần | Nội dung |
| :--- | :--- |
| **Mã và tên Use Case** | UC-19 – Đánh giá gia sư sau buổi học |
| **Tác nhân (Actors)** | Học viên |
| **Mục tiêu (Objective)** | Ghi nhận điểm đánh giá (1–5 sao) và nhận xét của học viên cho từng buổi học đã hoàn tất, đồng thời cập nhật lại tổng số sao và điểm trung bình trên hồ sơ gia sư. |
| **Tiền điều kiện (Pre-conditions)** | Học viên đã đăng nhập (`role = student`, `status = active`); có đơn ghi danh thuộc khóa học ở một trong các trạng thái `active`, `completed` hoặc `abandoned`; buổi học mục tiêu có `status = completed` và chưa từng được học viên đánh giá. |
| **Hậu điều kiện (Post-conditions)** | Một bản ghi mới được tạo trong `teacher_ratings` với khóa duy nhất `(enrollment_id, course_session_id)`; hai cột `rating_total` và `rating_avg_month` của `teacher_profiles` được tính lại chính xác. |
| **Mô tả tóm tắt (Description)** | Học viên chọn số sao từ 1 đến 5 và nhập nhận xét tùy chọn cho buổi học đã hoàn thành. Hệ thống khóa dòng hồ sơ gia sư bằng `lockForUpdate()`, kiểm tra trùng đánh giá, lưu bản ghi đánh giá và tính lại tổng sao cộng dồn cùng điểm trung bình. |

*Luồng tương tác chính (Main interactions):*

| Bước | Hành động của tác nhân (Actions of actor) | Phản hồi / xử lý của hệ thống (Actions of system) |
| :--- | :--- | :--- |
| 1 | Học viên mở trang chi tiết khóa học đã ghi danh (`/student/courses/{enrollment}`). | Hệ thống trả danh sách các buổi học kèm thuộc tính tính toán `can_rate` (`true` khi đơn hợp lệ, buổi học ở trạng thái `completed` và chưa có `rated_stars`). |
| 2 | Học viên chọn số sao (`1..5`), nhập nhận xét (tùy chọn, tối đa 2000 ký tự) và gửi biểu mẫu đánh giá (`POST /api/teacher-ratings`). | `TeacherRatingController::store` kiểm tra định dạng dữ liệu đầu vào và xác minh bản ghi `enrollment` thuộc về học viên đang đăng nhập. |
| 3 | | `RatingService::addRating` kiểm tra buổi học thuộc đúng khóa học của đơn ghi danh, trạng thái đơn nằm trong `['active', 'completed', 'abandoned']` và `session.status === 'completed'`. |
| 4 | | Trong `DB::transaction` (thử lại tối đa 3 lần nếu deadlock), hệ thống khóa bản ghi `teacher_profiles` bằng `lockForUpdate()`, kiểm tra chưa tồn tại bản ghi đánh giá cho cặp `(enrollment_id, course_session_id)`. |
| 5 | | Hệ thống tạo bản ghi `teacher_ratings` (với `month_key` lấy từ `session.scheduled_at` theo định dạng `Y-m`), gọi `recalculateTotal()` để tính `SUM(stars)` và `AVG(stars)` trên toàn bộ đánh giá của gia sư, cập nhật `rating_total` và `rating_avg_month` (làm tròn 2 chữ số thập phân) rồi trả HTTP 201. |

*Luồng ngoại lệ (Exceptional interactions):*

| Bước phát sinh | Hành động của tác nhân | Xử lý của hệ thống |
| :--- | :--- | :--- |
| 2 | Học viên gửi `enrollment_id` của người khác hoặc gửi số sao ngoài khoảng 1–5. | Hệ thống trả HTTP 403 (không đúng chủ đơn) hoặc HTTP 422 (dữ liệu không hợp lệ). |
| 3 | Buổi học chưa kết thúc (`scheduled`), bị bỏ lỡ (`missed`), không thuộc khóa của đơn ghi danh, hoặc đơn ghi danh đang ở trạng thái `pending_confirmation` / `rejected`. | Hệ thống chặn và trả HTTP 409 kèm thông báo cụ thể. |
| 4 | Học viên gửi đánh giá lại cho buổi học đã đánh giá trước đó (kể cả bấm gửi hai lần đồng thời). | Khóa `lockForUpdate()` kết hợp chỉ mục duy nhất `teacher_ratings_enrollment_session_unique` chặn bản ghi trùng và trả HTTP 409 ("Bạn đã đánh giá buổi học này"). |

---

#### 8) Đặc tả chức năng bổ sung từ mã nguồn: Khóa và mở khóa tài khoản người dùng

*Ghi chú phạm vi:* Chức năng khóa và mở khóa tài khoản đã được triển khai đầy đủ trong phân hệ quản trị người dùng (`Api\Admin\UserController::updateStatus`, `UserSuspensionService` và lệnh định kỳ `schedule:lift-suspensions`), nhưng không tách thành sơ đồ riêng trong bộ 20 sơ đồ Use Case rút gọn (`UC-01` đến `UC-20`). Dưới đây là bảng đặc tả chi tiết theo đúng logic thực tế trong mã nguồn.

*Bảng 2.11. Đặc tả chi tiết chức năng khóa và mở khóa tài khoản người dùng*

| Thành phần | Nội dung |
| :--- | :--- |
| **Tên chức năng** | Khóa và mở khóa tài khoản người dùng (Quản trị tài khoản) |
| **Tác nhân (Actors)** | Quản trị viên (chính), Hệ thống / Scheduler (phụ – tự mở khóa khi hết hạn), Dịch vụ SMTP (phụ) |
| **Mục tiêu (Objective)** | Tạm khóa có thời hạn (1–365 ngày) hoặc khóa vĩnh viễn tài khoản vi phạm kèm lý do bắt buộc; mở khóa thủ công hoặc tự động khi hết thời hạn tạm khóa, đồng thời thông báo qua hệ thống và email. |
| **Tiền điều kiện (Pre-conditions)** | Quản trị viên đã đăng nhập (`role = admin`, `status = active`); tài khoản mục tiêu tồn tại, không phải chính quản trị viên đang thao tác và không có vai trò `admin`. |
| **Hậu điều kiện (Post-conditions)** | Trạng thái `users.status` chuyển thành `suspended`, `banned` hoặc `active`; bản ghi lịch sử được tạo mới hoặc đóng (`lifted_at`, `lifted_by`) trong `user_suspensions`; khi khóa, mọi Sanctum token bị thu hồi ngay và phiên web bị chặn ở `EnsureUserIsActive`; thông báo và email được gửi đến chủ tài khoản. |
| **Mô tả tóm tắt (Description)** | Quản trị viên chọn trạng thái khóa có thời hạn (`suspended`), khóa vĩnh viễn (`banned`) kèm lý do tối thiểu 5 ký tự, hoặc mở khóa (`active`). Hệ thống lưu đầy đủ lịch sử đợt khóa trong `user_suspensions`, thu hồi phiên truy cập ngay lập tức khi khóa và tự động mở lại các tài khoản tạm khóa đã hết hạn qua tác vụ chạy mỗi giờ. |

*Luồng tương tác chính (Main interactions):*

| Bước | Hành động của tác nhân (Actions of actor) | Phản hồi / xử lý của hệ thống (Actions of system) |
| :--- | :--- | :--- |
| 1 | Quản trị viên mở trang Quản lý người dùng (`/admin/users`), tìm kiếm hoặc lọc tài khoản và mở thao tác cập nhật trạng thái. | Hệ thống hiển thị thông tin tài khoản cùng trạng thái khóa hiện hành (nếu có) lấy từ `UserAdminService::decorate`. |
| 2a | Trường hợp khóa tài khoản: Quản trị viên chọn trạng thái `suspended` (nhập `duration_days` từ 1 đến 365 ngày hoặc thời điểm tương lai `until` không quá 365 ngày) hoặc `banned` (vĩnh viễn), nhập lý do (5–1000 ký tự) và xác nhận (`PATCH /api/admin/users/{user}/status`). | Hệ thống kiểm tra tài khoản mục tiêu không phải chính mình và không có `role = admin`, kiểm tra hợp lệ lý do và mốc thời gian. |
| 3a | | Trong `DB::transaction` với `lockForUpdate()` trên `users`, `UserSuspensionService::suspend` đóng các đợt khóa cũ chưa mở (nếu có), tạo bản ghi mới trong `user_suspensions` (`source = admin`, `reason`, `suspended_from`, `suspended_until`, `suspended_by`), cập nhật `users.status` (`suspended` hoặc `banned`) và gọi `$u->tokens()->delete()`. |
| 4a | | Hệ thống lưu thông báo `account.suspended` cho người dùng và gọi `AccountNoticeMailer::sendSuspended` gửi email `UserSuspendedMail` nêu rõ thời hạn và lý do khóa. |
| 2b | Trường hợp mở khóa thủ công: Quản trị viên chọn trạng thái `active` (`PATCH /api/admin/users/{user}/status`). | Trong `DB::transaction` với `lockForUpdate()`, `UserSuspensionService::lift` cập nhật `lifted_at = now()`, `lifted_by = admin.id` cho các đợt khóa chưa đóng, chuyển `users.status = active`, gửi thông báo `account.unsuspended` và email `UserUnsuspendedMail`. |
| 2c | Trường hợp hết hạn tạm khóa: Tác vụ định kỳ `schedule:lift-suspensions` chạy mỗi giờ. | `UserSuspensionService::liftExpired` quét các bản ghi `user_suspensions` có `lifted_at IS NULL` và `suspended_until <= now()`. Với từng bản ghi, hệ thống khóa dòng trong transaction, đặt `lifted_at = now()`; nếu người dùng đang ở trạng thái `suspended` và không còn đợt khóa hiệu lực nào khác, hệ thống chuyển `users.status = active`, gửi thông báo và email mở khóa tự động. |

*Luồng ngoại lệ (Exceptional interactions):*

| Bước phát sinh | Hành động của tác nhân | Xử lý của hệ thống |
| :--- | :--- | :--- |
| 2a, 2b | Quản trị viên cố thay đổi trạng thái của chính mình hoặc của một tài khoản `admin` khác. | Hệ thống từ chối và trả HTTP 422 (tự khóa mình) hoặc HTTP 403 (không được đổi trạng thái admin). |
| 2a | Lý do khóa dưới 5 ký tự, chọn `suspended` nhưng không chọn `duration_days` / `until`, thời điểm `until` nằm trong quá khứ hoặc vượt quá 365 ngày. | Hệ thống từ chối và trả lỗi xác thực HTTP 422. |
| 2b | Tài khoản vốn đang ở trạng thái `active` khi quản trị viên gửi lệnh mở khóa. | Phương thức `lift()` trả `false`, không tạo thông báo và không gửi email lặp. |
| 2c | Tài khoản đang ở trạng thái `banned` (khóa vĩnh viễn, `suspended_until = null`). | Tác vụ `liftExpired()` bỏ qua hoàn toàn; tài khoản bị cấm chỉ có thể mở lại khi quản trị viên thao tác thủ công. |

---

## 2.3. Thiết kế biểu đồ lớp

### 2.3.1. Xác định các lớp thực thể và mối quan hệ

Dựa trên cấu trúc cơ sở dữ liệu thực tế (`database/migrations/` và `giasu_struct.sql`) cùng 21 lớp thực thể Eloquent trong thư mục `app/Models/` (ngoại trừ các bảng hạ tầng của Laravel như `cache`, `jobs`, `sessions`, `personal_access_tokens`, `password_reset_tokens`, `migrations`), hệ thống gồm 21 lớp thực thể nghiệp vụ và 01 bảng trung gian (`post_likes`). Các lớp được phân thành 5 nhóm nghiệp vụ để tổ chức rõ ràng theo đúng chức năng quản lý:

1. Nhóm Tài khoản và Hồ sơ gia sư: `User`, `UserSuspension`, `TeacherProfile`, `TeacherLocation`, `TeacherDocument`.
2. Nhóm Khóa học, Buổi học và Học liệu: `Course`, `CourseMaterial`, `CourseSession`, `CourseSessionMaterial`, `LiveSession`.
3. Nhóm Ghi danh, Đánh giá và Kỷ luật gia sư: `Enrollment`, `TeacherRating`, `TeacherSuspension`.
4. Nhóm Cộng đồng, Thành tích và Điểm danh: `Post`, `PostAttachment`, `Comment`, `StudentAchievement`, `StudentAttendance` (cùng bảng trung gian `post_likes`).
5. Nhóm Thông báo và Quản trị hệ thống: `Notification`, `SiteBanner`, `SystemConfig`.

Bảng 2.12 trình bày chi tiết các thuộc tính chính, phương thức nghiệp vụ tiêu biểu và ý nghĩa của từng lớp thực thể trong mã nguồn.

*Bảng 2.12. Mô tả các lớp thực thể nghiệp vụ của hệ thống*

| Nhóm | Tên lớp (Bảng CSDL) | Thuộc tính chính | Phương thức nghiệp vụ chính | Ý nghĩa |
| :--- | :--- | :--- | :--- | :--- |
| 1 | `User` (`users`) | `id` (UUID), `full_name`, `birth_year`, `email` (unique), `phone`, `password_hash`, `avatar_url`, `role` (`student`/`teacher`/`admin`), `status` (`active`/`suspended`/`banned`), `last_seen_at` | `isActive()`, `isSuspended()`, `isOnline()`, `teacherApprovalMessage()`, `toOwnerArray()` | Lưu tài khoản và trạng thái hoạt động của học viên, gia sư và quản trị viên. |
| 1 | `UserSuspension` (`user_suspensions`) | `id` (UUID), `user_id`, `source`, `reason`, `suspended_from`, `suspended_until`, `suspended_by`, `lifted_at`, `lifted_by` | `scopeEffective()`, `isPermanent()`, `toAdminArray()` | Lưu lịch sử các đợt khóa tài khoản (có thời hạn hoặc vĩnh viễn) và thao tác mở khóa do quản trị viên hoặc tác vụ nền thực hiện. |
| 1 | `TeacherProfile` (`teacher_profiles`) | `id` (UUID), `user_id` (unique), `bio`, `experience`, `subjects`, `experience_years`, `review_status` (`pending`/`approved`/`rejected`), `review_note`, `rating_avg_month`, `rating_total` | `isApproved()`, `canTeach()`, `isOnlineNow()`, `publicLocation()` | Mở rộng thông tin chuyên môn, trạng thái duyệt hồ sơ và điểm đánh giá tổng hợp cho tài khoản có vai trò gia sư. |
| 1 | `TeacherLocation` (`teacher_locations`) | `id` (UUID), `teacher_id` (unique), `lat`, `lng`, `is_online`, `updated_at` | `teacher()` | Lưu tọa độ địa lý gần nhất và trạng thái trực tuyến của gia sư phục vụ lọc trên bản đồ Leaflet. |
| 1 | `TeacherDocument` (`teacher_documents`) | `id` (UUID), `teacher_id`, `type` (`id_card`/`degree`/`certificate`/`other`/`cv`), `original_name`, `path`, `mime_type`, `size`, `ocr_text`, `display_text`, `is_public`, `review_status` | `teacher()` | Quản lý tệp CV, bằng cấp, chứng chỉ của gia sư, chuỗi gợi ý OCR từ Gemini và trạng thái kiểm duyệt công khai. |
| 2 | `Course` (`courses`) | `id` (UUID), `teacher_id`, `subject`, `description`, `thumbnail_url`, `num_live_sessions`, `max_students`, `status` (`draft`/`published`/`closed`), `abandoned_at`, `approval_status`, `submitted_at`, `reviewed_by`, `reviewed_at`, `rejection_reason` | `reviewState()`, `reviewBadge()`, `seatsTaken()`, `seatsLeft()`, `hasStarted()`, `isOpenForEnrollment()` | Quản lý thông tin khóa học, quy trình gửi duyệt và công khai khóa học, kiểm soát sĩ số và trạng thái đóng/nghỉ ngang. |
| 2 | `CourseMaterial` (`course_materials`) | `id` (UUID), `course_id`, `type` (`document`/`video`), `title`, `file_url`, `file_path`, `original_name`, `mime_type`, `size`, `downloadable` | `isVideo()`, `course()` | Lưu tài liệu tải lên hoặc liên kết video ở cấp độ toàn khóa học. |
| 2 | `CourseSession` (`course_sessions`) | `id` (UUID), `course_id`, `session_no`, `title`, `scheduled_at`, `reminder_sent_at`, `duration_minutes`, `status` (`scheduled`/`completed`/`missed`/`cancelled`) | `scheduleState()`, `displayStatus()`, `displayMinutes()`, `endsAt()`, `hasRecording()`, `minValidMinutes()`, `isValidDuration()` | Đại diện cho từng buổi học thuộc khóa, quản lý lịch hẹn, thời lượng thực tế và kết quả chốt buổi. |
| 2 | `CourseSessionMaterial` (`course_session_materials`) | `id` (UUID), `session_id`, `original_name`, `stored_name` (unique), `size_bytes`, `mime_type`, `uploaded_by`, `created_at` | `session()`, `uploader()` | Lưu tệp tài liệu được gia sư tải lên và chia sẻ ngay trong một buổi học trực tuyến cụ thể. |
| 2 | `LiveSession` (`live_sessions`) | `id` (UUID), `course_session_id` (unique), `room_id`, `started_at`, `ended_at`, `recording_url`, `egress_id` | `isOpen()`, `courseSession()` | Gắn thông tin phòng học trực tuyến LiveKit và bản ghi Egress với từng buổi học. |
| 3 | `Enrollment` (`enrollments`) | `id` (UUID), `course_id`, `student_id`, `status` (`pending_confirmation`/`active`/`rejected`/`cancelled`/`abandoned`/`completed`), `material_access_expires_at`, `missed_session_count`, `confirmed_at` | `scopeAwaitingTeacher()`, `canViewMaterials()` | Ghi nhận đơn đăng ký của học viên vào khóa học, theo dõi tiến trình xác nhận, số buổi bỏ lỡ và thời hạn ân hạn tài liệu. |
| 3 | `TeacherRating` (`teacher_ratings`) | `id` (UUID), `teacher_id`, `enrollment_id`, `course_session_id`, `stars` (1..5), `comment`, `month_key` | `teacher()`, `enrollment()` | Lưu đánh giá sao và nhận xét của học viên theo từng buổi học đã hoàn tất (duy nhất theo cặp `enrollment_id`, `course_session_id`). |
| 3 | `TeacherSuspension` (`teacher_suspensions`) | `id` (UUID), `teacher_id`, `month_key`, `avg_rating`, `suspended_from`, `suspended_until`, `lifted_at` | `teacher()` | Lưu lịch sử tạm ngưng hoạt động của gia sư theo tháng (duy nhất theo `teacher_id`, `month_key`). |
| 4 | `Post` (`posts`) | `id` (UUID), `author_id`, `content`, `status` (`pending`/`approved`/`rejected`) | `author()`, `comments()`, `likes()`, `attachments()` | Lưu bài viết của người dùng trong khu vực cộng đồng cùng trạng thái kiểm duyệt. |
| 4 | `PostAttachment` (`post_attachments`) | `id` (UUID), `post_id`, `path`, `original_name`, `mime_type`, `size` | `getUrlAttribute()`, `getIsImageAttribute()` | Lưu tệp hình ảnh hoặc tài liệu đính kèm trong một bài viết cộng đồng. |
| 4 | `Comment` (`comments`) | `id` (UUID), `post_id`, `author_id`, `content` | `post()`, `author()` | Lưu bình luận của người dùng dưới từng bài viết cộng đồng. |
| 4 | `StudentAchievement` (`student_achievements`) | `id` (UUID), `student_id`, `teacher_id`, `level`, `description`, `evidence_url`, `evidence_image_path`, `status`, `reviewed_at` | `getHasEvidenceImageAttribute()`, `student()`, `teacher()` | Lưu thành tích học tập do học viên gửi kèm minh chứng, liên kết tùy chọn với gia sư hướng dẫn để xét duyệt vinh danh. |
| 4 | `StudentAttendance` (`student_attendances`) | `id` (UUID), `student_id`, `checked_in_on` | `student()` | Ghi nhận lượt điểm danh hằng ngày của học viên (duy nhất theo `student_id`, `checked_in_on`) để tính chuỗi ngày điểm danh. |
| 5 | `Notification` (`notifications`) | `id` (UUID), `user_id`, `type`, `title`, `body`, `link_url`, `read_at` | `scopeUnread()`, `user()` | Lưu thông báo nội bộ theo sự kiện nghiệp vụ hiển thị trên chuông thông báo của người dùng. |
| 5 | `SiteBanner` (`site_banners`) | `id` (bigint), `slot`, `image_path`, `title`, `link_url`, `is_active`, `sort_order`, `updated_by` | `isMultiple()`, `forSlot()`, `activeForSlot()`, `url()` | Quản lý hình ảnh banner hiển thị tại các vị trí trên trang chủ và các phân hệ. |
| 5 | `SystemConfig` (`system_configs`) | `id` (bigint), `key` (unique), `value`, `description` | `getValue()`, `setValue()` | Lưu cặp khóa – giá trị cho các tham số nghiệp vụ động có thể điều chỉnh từ trang quản trị. |

#### Phân tích các mối quan hệ giữa các lớp thực thể

Áp dụng chuẩn phân loại quan hệ trong UML (Association – kết hợp, Composition – hợp thành gắn liền vòng đời `ON DELETE CASCADE`, Aggregation – tụ hợp), các mối quan hệ chính trong hệ thống được xác định như sau:

1. Quan hệ Composition (Hợp thành – bản số `1` đến `0..1` hoặc `1` đến `0..*`):
   - `User` `1` *-- `0..1` `TeacherProfile`: Mỗi tài khoản có tối đa một hồ sơ gia sư (`user_id` duy nhất); khi xóa `User`, `TeacherProfile` bị xóa theo (`ON DELETE CASCADE`).
   - `TeacherProfile` `1` *-- `0..1` `TeacherLocation`: Mỗi gia sư có tối đa một bản ghi vị trí hiện tại (`teacher_id` duy nhất).
   - `TeacherProfile` `1` *-- `0..*` `TeacherDocument`: Hồ sơ gia sư sở hữu tập hợp giấy tờ, CV và chứng chỉ.
   - `Course` `1` *-- `1..*` `CourseSession`: Khóa học gồm từ 1 đến 100 buổi học có số thứ tự `session_no` duy nhất trong khóa.
   - `Course` `1` *-- `0..*` `CourseMaterial`: Khóa học sở hữu các tài liệu và video cấp khóa.
   - `CourseSession` `1` *-- `0..1` `LiveSession`: Mỗi buổi học gắn tối đa một phiên phòng trực tuyến LiveKit (`course_session_id` duy nhất).
   - `CourseSession` `1` *-- `0..*` `CourseSessionMaterial`: Mỗi buổi học sở hữu các tệp tài liệu tải lên trong buổi live.
   - `Post` `1` *-- `0..*` `PostAttachment` và `Post` `1` *-- `0..*` `Comment`: Tệp đính kèm và bình luận tồn tại phụ thuộc vào bài viết.
   - `User` `1` *-- `0..*` `Notification`, `User` `1` *-- `0..*` `StudentAttendance`, `User` `1` *-- `0..*` `UserSuspension`: Thông báo, lượt điểm danh và lịch sử khóa gắn trực tiếp với tài khoản người dùng.
2. Quan hệ Association (Kết hợp – liên kết nghiệp vụ giữa các lớp độc lập):
   - `TeacherProfile` `1` -- `0..*` `Course`: Một gia sư tạo và giảng dạy nhiều khóa học.
   - `User` `0..1` -- `0..*` `Course` (vai trò `reviewer` qua `reviewed_by`, `ON DELETE SET NULL`): Quản trị viên thực hiện xét duyệt khóa học.
   - `User` `0..1` -- `0..*` `UserSuspension` (vai trò `suspended_by` và `lifted_by`, `ON DELETE SET NULL`): Quản trị viên thực hiện khóa hoặc mở khóa tài khoản.
   - `User` `1` -- `0..*` `Enrollment` và `Course` `1` -- `0..*` `Enrollment`: `Enrollment` đóng vai trò lớp liên kết nghiệp vụ giữa học viên (`User`) và khóa học (`Course`), cho phép một học viên đăng ký nhiều khóa (và đăng ký lại nếu đơn trước bị từ chối/hủy) và một khóa có nhiều học viên.
   - `Enrollment` `1` -- `0..*` `TeacherRating`, `CourseSession` `1` -- `0..*` `TeacherRating`, `TeacherProfile` `1` -- `0..*` `TeacherRating`: Một đơn ghi danh có thể phát sinh nhiều lượt đánh giá, mỗi lượt gắn duy nhất với một buổi học đã hoàn tất (`enrollment_id`, `course_session_id`) và cộng dồn vào hồ sơ gia sư.
   - `User` `1` -- `0..*` `StudentAchievement` và `TeacherProfile` `0..1` -- `0..*` `StudentAchievement` (`ON DELETE SET NULL`): Thành tích thuộc về học viên và có thể gắn tùy chọn với gia sư hướng dẫn.
   - `User` `0..1` -- `0..*` `SiteBanner` (`updated_by`, `ON DELETE SET NULL`): Quản trị viên cập nhật banner.
3. Quan hệ nhiều – nhiều (`*..*`) qua bảng trung gian:
   - `User` `0..*` -- `0..*` `Post`: Thực hiện thông qua bảng trung gian `post_likes` với khóa chính ghép `(post_id, user_id)` và thuộc tính quan hệ `reaction` (mặc định `'like'`), ánh xạ trong Eloquent bằng `belongsToMany(User::class, 'post_likes')->withPivot('reaction')`.
4. Lớp cấu hình độc lập:
   - `SystemConfig` không có khóa ngoại trực tiếp tới các bảng nghiệp vụ nhưng được các dịch vụ (`CourseSessionService`, `CourseSession`, `Admin\ConfigController`) truy xuất theo khóa (`key`).

### 2.3.2. Biểu đồ lớp tổng thể (Class Diagram)

> [Chèn Hình 2.21: Biểu đồ lớp tổng thể của hệ thống]

Biểu đồ lớp tổng thể dưới đây mô hình hóa đầy đủ 21 lớp thực thể nghiệp vụ cùng các thuộc tính, phương thức nghiệp vụ chính, loại quan hệ và bản số tương ứng với mã nguồn thực tế.

```mermaid
classDiagram
    direction LR

    class User {
        +UUID id
        +string full_name
        +int birth_year
        +string email
        +string phone
        +string password_hash
        +string avatar_url
        +enum role
        +enum status
        +timestamp last_seen_at
        +isActive() bool
        +isSuspended() bool
        +isOnline() bool
        +teacherApprovalMessage() string
    }

    class UserSuspension {
        +UUID id
        +UUID user_id
        +string source
        +text reason
        +datetime suspended_from
        +datetime suspended_until
        +UUID suspended_by
        +datetime lifted_at
        +UUID lifted_by
        +isPermanent() bool
    }

    class TeacherProfile {
        +UUID id
        +UUID user_id
        +text bio
        +text experience
        +string subjects
        +int experience_years
        +enum review_status
        +text review_note
        +float rating_avg_month
        +int rating_total
        +isApproved() bool
        +canTeach() bool
        +isOnlineNow() bool
        +publicLocation() array
    }

    class TeacherLocation {
        +UUID id
        +UUID teacher_id
        +decimal lat
        +decimal lng
        +bool is_online
        +timestamp updated_at
    }

    class TeacherDocument {
        +UUID id
        +UUID teacher_id
        +enum type
        +string original_name
        +string path
        +string mime_type
        +int size
        +text ocr_text
        +string display_text
        +bool is_public
        +enum review_status
    }

    class Course {
        +UUID id
        +UUID teacher_id
        +string subject
        +text description
        +string thumbnail_url
        +int num_live_sessions
        +int max_students
        +enum status
        +string approval_status
        +timestamp submitted_at
        +UUID reviewed_by
        +timestamp reviewed_at
        +text rejection_reason
        +timestamp abandoned_at
        +reviewState() string
        +seatsTaken() int
        +seatsLeft() int
        +hasStarted() bool
        +isOpenForEnrollment() bool
    }

    class CourseMaterial {
        +UUID id
        +UUID course_id
        +enum type
        +string title
        +string file_url
        +string file_path
        +bool downloadable
        +isVideo() bool
    }

    class CourseSession {
        +UUID id
        +UUID course_id
        +int session_no
        +string title
        +datetime scheduled_at
        +timestamp reminder_sent_at
        +int duration_minutes
        +enum status
        +scheduleState() string
        +displayStatus() string
        +hasRecording() bool
        +isValidDuration() bool
    }

    class CourseSessionMaterial {
        +UUID id
        +UUID session_id
        +string original_name
        +string stored_name
        +int size_bytes
        +string mime_type
        +UUID uploaded_by
    }

    class LiveSession {
        +UUID id
        +UUID course_session_id
        +string room_id
        +timestamp started_at
        +timestamp ended_at
        +string recording_url
        +string egress_id
        +isOpen() bool
    }

    class Enrollment {
        +UUID id
        +UUID course_id
        +UUID student_id
        +enum status
        +timestamp material_access_expires_at
        +int missed_session_count
        +timestamp confirmed_at
        +canViewMaterials() bool
    }

    class TeacherRating {
        +UUID id
        +UUID teacher_id
        +UUID enrollment_id
        +UUID course_session_id
        +int stars
        +text comment
        +string month_key
    }

    class TeacherSuspension {
        +UUID id
        +UUID teacher_id
        +string month_key
        +float avg_rating
        +datetime suspended_from
        +datetime suspended_until
        +timestamp lifted_at
    }

    class Post {
        +UUID id
        +UUID author_id
        +text content
        +enum status
    }

    class PostAttachment {
        +UUID id
        +UUID post_id
        +string path
        +string original_name
        +string mime_type
        +int size
    }

    class Comment {
        +UUID id
        +UUID post_id
        +UUID author_id
        +text content
    }

    class StudentAchievement {
        +UUID id
        +UUID student_id
        +UUID teacher_id
        +string level
        +text description
        +string evidence_url
        +string evidence_image_path
        +enum status
        +timestamp reviewed_at
    }

    class StudentAttendance {
        +UUID id
        +UUID student_id
        +date checked_in_on
    }

    class Notification {
        +UUID id
        +UUID user_id
        +string type
        +string title
        +text body
        +string link_url
        +timestamp read_at
    }

    class SiteBanner {
        +bigint id
        +string slot
        +string image_path
        +string title
        +string link_url
        +bool is_active
        +int sort_order
        +UUID updated_by
        +url() string
    }

    class SystemConfig {
        +bigint id
        +string key
        +string value
        +text description
        +getValue(key, default) mixed
        +setValue(key, value) void
    }

    User "1" *-- "0..1" TeacherProfile : sở hữu
    User "1" *-- "0..*" UserSuspension : bị khóa
    User "0..1" -- "0..*" UserSuspension : thực hiện khóa/mở
    User "1" *-- "0..*" Notification : nhận
    User "1" *-- "0..*" StudentAttendance : điểm danh
    User "1" -- "0..*" Enrollment : đăng ký
    User "1" -- "0..*" Post : tác giả
    User "0..*" -- "0..*" Post : bày tỏ cảm xúc (post_likes)
    User "1" -- "0..*" Comment : bình luận
    User "1" -- "0..*" StudentAchievement : gửi thành tích
    User "0..1" -- "0..*" Course : xét duyệt
    User "0..1" -- "0..*" SiteBanner : cập nhật
    User "1" -- "0..*" CourseSessionMaterial : tải lên

    TeacherProfile "1" *-- "0..1" TeacherLocation : vị trí
    TeacherProfile "1" *-- "0..*" TeacherDocument : giấy tờ
    TeacherProfile "1" -- "0..*" Course : giảng dạy
    TeacherProfile "1" -- "0..*" TeacherRating : được đánh giá
    TeacherProfile "1" *-- "0..*" TeacherSuspension : lịch sử tạm ngưng
    TeacherProfile "0..1" -- "0..*" StudentAchievement : hướng dẫn

    Course "1" *-- "0..*" CourseMaterial : gồm học liệu
    Course "1" *-- "1..*" CourseSession : gồm buổi học
    Course "1" -- "0..*" Enrollment : có ghi danh

    CourseSession "1" *-- "0..1" LiveSession : mở phòng live
    CourseSession "1" *-- "0..*" CourseSessionMaterial : gồm tài liệu buổi
    CourseSession "1" -- "0..*" TeacherRating : được chấm điểm

    Enrollment "1" -- "0..*" TeacherRating : đánh giá

    Post "1" *-- "0..*" PostAttachment : đính kèm
    Post "1" *-- "0..*" Comment : có bình luận
```

---

## 2.4. Phân tích tương tác và luồng xử lý hệ thống

### 2.4.1. Biểu đồ hoạt động (Activity Diagram)

Biểu đồ hoạt động mô tả trình tự các bước xử lý, điểm rẽ nhánh theo điều kiện (`guard`) và cách xử lý ngoại lệ giữa các phân vùng trách nhiệm (swimlane) của người dùng, hệ thống và dịch vụ bên ngoài. Dưới đây là phân tích bốn luồng hoạt động nghiệp vụ chính tương ứng với mã nguồn đã triển khai.

#### a) Luồng hoạt động đăng ký và xét duyệt hồ sơ gia sư

> [Chèn Hình 2.22: Biểu đồ hoạt động quy trình đăng ký và xét duyệt hồ sơ gia sư]

Quy trình bắt đầu khi Khách mở biểu mẫu đăng ký gia sư, nhập thông tin tài khoản, giới thiệu chuyên môn, kinh nghiệm, tải ảnh CV và tùy chọn tải tối đa 5 ảnh chứng chỉ. Hệ thống kiểm tra hợp lệ dữ liệu đầu vào (định dạng email chưa tồn tại, độ dài mật khẩu tối thiểu 8 ký tự, `bio` tối thiểu 50 ký tự, `experience` tối thiểu 20 ký tự, MIME thật của ảnh thuộc `image/jpeg`, `image/png`, `image/webp` và dung lượng không quá 5 MB mỗi tệp). Nếu không hợp lệ, luồng quay lại biểu mẫu và hiển thị lỗi từng trường.

Khi dữ liệu hợp lệ, hệ thống mở một giao dịch cơ sở dữ liệu (`DB::transaction`) để tạo đồng thời bản ghi `users`, `teacher_profiles` (`review_status = pending`) và các bản ghi `teacher_documents` sau khi lưu tệp vào đĩa riêng tư `local`. Nếu phát sinh lỗi khi lưu tệp hoặc ghi cơ sở dữ liệu, giao dịch hoàn tác và hệ thống xóa sạch các tệp đã ghi vào ổ đĩa. Nếu thành công, hệ thống gửi thông báo tới quản trị viên và gia sư, lập lịch gọi Gemini OCR ở bước hậu xử lý (`afterResponse`) cho từng chứng chỉ (nếu có `GEMINI_API_KEY`) rồi chuyển hướng gia sư về trang đăng nhập.

Ở nhánh xét duyệt, quản trị viên mở danh sách hồ sơ chờ duyệt, xem ảnh giấy tờ qua URL có chữ ký và đối chiếu gợi ý OCR trong cột `ocr_text`. Hệ thống khóa bản ghi hồ sơ bằng `lockForUpdate()` để ngăn hai quản trị viên duyệt trùng. Tại điểm rẽ nhánh quyết định:
- Nếu chấp nhận: hồ sơ chuyển sang `approved`, `review_note = null`, hệ thống gửi thông báo và email `TeacherApprovedMail`, từ đó gia sư có thể đăng nhập và tạo khóa học.
- Nếu từ chối: quản trị viên phải nhập lý do tối thiểu 10 ký tự; hồ sơ chuyển sang `rejected`, lưu `review_note`, gửi thông báo và email `TeacherRejectedMail`. Mọi lỗi gửi email SMTP chỉ ghi vào log để không làm hỏng kết quả duyệt đã lưu.

#### b) Luồng hoạt động tạo, gửi duyệt và xét duyệt khóa học

> [Chèn Hình 2.23: Biểu đồ hoạt động quy trình tạo, gửi duyệt và xét duyệt khóa học]

Gia sư có hồ sơ `approved` và tài khoản `active` khởi tạo khóa học bằng cách khai báo môn học, số buổi live (`1..100`), sĩ số tối đa, lịch từng buổi học và tài liệu/video đính kèm. Hệ thống sử dụng khóa nguyên tử `Cache::lock` theo mã người dùng (20 giây) để loại trừ thao tác bấm gửi đúp; nếu khóa đang bận thì trả HTTP 429. Trong `DB::transaction`, hệ thống tạo bản ghi `courses` (`status = draft`), sinh đủ `n` bản ghi `course_sessions` ở trạng thái `scheduled` (sắp xếp tăng dần theo thời gian đã quy đổi về múi giờ ứng dụng) và lưu tài liệu vào `course_materials`. Nếu lỗi xảy ra ở bước tải tệp hoặc ghi DB, các tệp đã ghi lên đĩa `local` được dọn sạch.

Tại điểm rẽ nhánh gửi duyệt:
- Nếu gia sư gửi duyệt ngay (`submit = 1`) hoặc gọi gửi duyệt sau đó (`POST /api/courses/{course}/publish`), hệ thống kiểm tra điều kiện buổi học đầu tiên chưa qua thời điểm hiện tại (`!hasStarted()`). Nếu đạt, khóa chuyển `approval_status = pending`, lưu `submitted_at` và thông báo quản trị viên. Khi đang ở trạng thái chờ duyệt, mọi thao tác chỉnh sửa khóa học hoặc thêm buổi học đều bị chặn (HTTP 409).
- Quản trị viên mở chi tiết khóa chờ duyệt và thực hiện xét duyệt trong giao dịch có `lockForUpdate()`. Nếu quản trị viên tự duyệt khóa của chính mình thì bị chặn (HTTP 403). Nếu duyệt, hệ thống kiểm tra lại gia sư vẫn `canTeach()` và buổi đầu chưa quá hạn rồi đặt `status = published`, `approval_status = approved` và thông báo gia sư. Nếu từ chối (yêu cầu lý do 5–1000 ký tự), hệ thống đặt `approval_status = rejected`, lưu `rejection_reason`, gửi thông báo trong web và email `CourseRejectedMail`.

#### c) Luồng hoạt động đăng ký khóa học và xác nhận ghi danh

> [Chèn Hình 2.24: Biểu đồ hoạt động quy trình đăng ký khóa học và xác nhận ghi danh]

Học viên tìm gia sư trên bản đồ Leaflet hoặc danh sách khóa học công khai, chọn khóa phù hợp và gửi yêu cầu đăng ký. Trong `DB::transaction`, hệ thống khóa bản ghi khóa học bằng `lockForUpdate()` để xử lý tuần tự các yêu cầu đồng thời, sau đó rẽ nhánh theo hai điều kiện kiểm tra:
- Kiểm tra học viên đã có đơn `pending_confirmation`, `active` hoặc `completed` ở cùng khóa chưa; nếu có, trả HTTP 409.
- Kiểm tra `isOpenForEnrollment()` gồm khóa phải `published`, chưa bắt đầu, gia sư vẫn `canTeach()` và số chỗ đã giữ (tính cả `pending_confirmation` và `active`) nhỏ hơn `max_students` nếu khóa giới hạn sĩ số; nếu không đạt, trả HTTP 409.

Khi thỏa mãn toàn bộ điều kiện, đơn `enrollments` được tạo với `status = pending_confirmation` và gia sư nhận thông báo. Tiếp theo, quy trình phân làm ba nhánh xử lý đơn:
1. Gia sư xác nhận (`confirm`): khóa dòng `enrollments`, kiểm tra trạng thái vẫn là `pending_confirmation` và khóa chưa bắt đầu (`!hasStarted()`). Nếu hợp lệ, cập nhật `status = active`, `confirmed_at = now()` và thông báo học viên.
2. Gia sư từ chối (`reject`): khóa dòng `enrollments`, chuyển `status = rejected`, giải phóng suất sĩ số và thông báo học viên.
3. Quá hạn tự động: nếu khóa học đã bắt đầu mà gia sư chưa xử lý, tác vụ định kỳ `schedule:expire-stale-enrollments` (chạy mỗi 5 phút) gọi `rejectStalePending()` để chuyển đơn sang `rejected`.

#### d) Luồng hoạt động tổ chức buổi học trực tuyến và đánh giá sau buổi học

> [Chèn Hình 2.25: Biểu đồ hoạt động quy trình buổi học trực tuyến và đánh giá gia sư]

Trước giờ hẹn tối đa 30 phút (`open_before_minutes`) và không muộn hơn 180 phút sau giờ hẹn (`missed_buffer_minutes`), gia sư bấm bắt đầu buổi live. Hệ thống kiểm tra trong giao dịch có `lockForUpdate()` trên `course_sessions`: nếu buổi học chưa có phiên live thì tạo mới `live_sessions` (`room_id` là UUID, `started_at = now()`); nếu phiên đang mở (gia sư kết nối lại sau khi rớt mạng) thì giữ nguyên phiên cũ và không gửi lặp thông báo. Ngoài giao dịch DB, hệ thống gọi LiveKit tạo phòng, kích hoạt Egress ghi hình (nếu có cấu hình S3) và cấp JWT token hai chiều cho gia sư. Học viên có ghi danh `active` yêu cầu vào phòng sẽ nhận JWT token riêng gắn với `identity = email`.

Khi gia sư bấm kết thúc (hoặc khi nhận webhook `room_finished` / tác vụ `schedule:detect-missed-sessions` đóng phiên vượt `auto_close_minutes = 300` phút), hệ thống khóa dòng `live_sessions`, ghi `ended_at`, tính `duration_minutes` rồi đối chiếu với tham số `min_session_minutes` (mặc định 120 phút) trong `system_configs`:
- Nếu `duration_minutes >= min_session_minutes`: buổi học chuyển sang `completed`. Hệ thống kiểm tra nếu không còn buổi `scheduled` nào thì đóng khóa (`courses.status = closed`), chuyển các đơn `active` sang `completed` và lên lịch xóa bản ghi S3 sau commit (`DB::afterCommit`). Lúc này học viên đủ điều kiện gửi đánh giá 1–5 sao một lần cho buổi học; hệ thống khóa `teacher_profiles` để lưu `teacher_ratings` và tính lại `rating_total`, `rating_avg_month`.
- Nếu `duration_minutes < min_session_minutes` (hoặc quá hạn `missed_buffer_minutes` mà gia sư không mở phòng): buổi học chuyển sang `missed`, tăng `missed_session_count` cho mọi đơn `active`. Nếu tổng số buổi `missed` của khóa vượt `abandon_threshold` (mặc định 3) và khóa có học viên đang học, khóa bị chuyển sang nghỉ ngang (`status = closed`, `abandoned_at = now()`), các buổi chưa dạy bị hủy (`cancelled`), học viên chuyển trạng thái `abandoned` với hạn xem tài liệu cộng thêm `material_access_grace_months` (mặc định 2 tháng) và bản ghi S3 được dọn sau khi commit.

---

### 2.4.2. Biểu đồ tuần tự (Sequence Diagram)

Mục này trình bày chi tiết 03 biểu đồ tuần tự cho các luồng tương tác trọng tâm của hệ thống theo cấu trúc tầng kiến trúc thực tế: `Actor` -> `View/UI` -> `Controller` -> `Service` -> `Model/DB` -> `External Service`.

#### 1) Luồng nộp hồ sơ gia sư và trích xuất chứng chỉ bằng OCR (Gemini API)

> [Chèn Hình 2.26: Biểu đồ tuần tự luồng nộp hồ sơ gia sư và trích xuất chứng chỉ bằng OCR]

```mermaid
sequenceDiagram
    autonumber
    actor Guest as Khách
    participant View as Giao diện Đăng ký (/register)
    participant AuthCtrl as AuthController
    participant RegSvc as TeacherRegistrationService
    participant NotifySvc as NotificationService
    participant DB as CSDL & Storage (local)
    participant Queue as Tác vụ hậu xử lý (afterResponse)
    participant GeminiSvc as GeminiOcrService
    participant GeminiAPI as Google Gemini API

    Guest->>View: Nhập thông tin, tải ảnh CV và chứng chỉ
    View->>AuthCtrl: POST /register (multipart/form-data)
    AuthCtrl->>AuthCtrl: Kiểm tra hợp lệ dữ liệu, MIME ảnh và dung lượng <= 5 MB

    alt Dữ liệu hoặc tệp không hợp lệ
        AuthCtrl-->>View: Lỗi xác thực (422 / redirect kèm lỗi)
        View-->>Guest: Hiển thị thông báo lỗi theo từng trường
    else Dữ liệu hợp lệ
        AuthCtrl->>DB: Bắt đầu DB::transaction
        AuthCtrl->>DB: Tạo User (role=teacher) và TeacherProfile (review_status=pending)
        AuthCtrl->>RegSvc: storeDocuments(profile, cv, credentials)
        RegSvc->>DB: Lưu tệp vào disk local & tạo bản ghi TeacherDocument (cv, certificate)
        alt Lỗi ghi tệp hoặc lỗi DB
            DB-->>AuthCtrl: Rollback giao dịch
            AuthCtrl->>DB: Xóa toàn bộ tệp đã lưu ($storedFiles)
            AuthCtrl-->>View: Trả lỗi hệ thống
        else Lưu thành công
            DB-->>AuthCtrl: Commit giao dịch
            AuthCtrl->>NotifySvc: notifyAdmins(admin.teacher_pending) & notify(teacher.profile_submitted)
            NotifySvc->>DB: Tạo bản ghi Notification
            AuthCtrl->>RegSvc: dispatchOcr(teacherProfile)
            RegSvc->>Queue: Đăng ký closure chạy afterResponse() cho từng certificate
            AuthCtrl-->>View: Redirect /login (201 / flash thông báo chờ duyệt)
            View-->>Guest: Hiển thị thông báo hồ sơ đang chờ Admin duyệt

            Note over Queue,GeminiAPI: Thực thi bất đồng bộ sau khi phản hồi HTTP đã gửi về trình duyệt
            Queue->>DB: Đọc bản ghi TeacherDocument theo docId
            Queue->>GeminiSvc: extractCertificateInfo(absolutePath, mimeType)
            GeminiSvc->>GeminiAPI: POST generateContent (header x-goog-api-key, ảnh base64)
            alt Gemini trả JSON hợp lệ
                GeminiAPI-->>GeminiSvc: 200 OK (topic, score, issuer, issued_year)
                GeminiSvc-->>Queue: Chuỗi JSON đã chuẩn hóa
                Queue->>DB: Cập nhật teacher_documents.ocr_text
            else Lỗi kết nối / timeout / JSON không hợp lệ
                GeminiAPI-->>GeminiSvc: Lỗi HTTP hoặc Exception
                GeminiSvc-->>Queue: Trả null & ghi log lỗi (đã che API key)
            end
        end
    end
```

*Giải thích từng bước xử lý:*
- Bước 1–2: Khách điền thông tin tài khoản, mô tả chuyên môn, kinh nghiệm, ảnh CV và ảnh chứng chỉ trên giao diện `/register` rồi gửi biểu mẫu dạng `multipart/form-data` đến `AuthController::register`.
- Bước 3–4: Controller kiểm tra ràng buộc nghiệp vụ, bao gồm kiểm tra MIME thực tế của ảnh và giới hạn tối đa 5 ảnh chứng chỉ; nếu vi phạm sẽ trả lỗi ngay mà không chạm vào cơ sở dữ liệu.
- Bước 5–9: Trong một `DB::transaction`, hệ thống tạo `User`, `TeacherProfile` và gọi `TeacherRegistrationService::storeDocuments` để lưu tệp vào đĩa riêng tư `local` cùng các bản ghi `TeacherDocument`. Nếu có ngoại lệ giữa chừng, giao dịch hoàn tác và toàn bộ tệp đã ghi trong `$storedFiles` bị xóa để tránh tệp mồ côi.
- Bước 10–14: Sau khi commit, `NotificationService` tạo thông báo cho quản trị viên và gia sư. `TeacherRegistrationService::dispatchOcr` đăng ký tác vụ chạy qua `dispatch(...)->afterResponse()` cho từng tệp có `type = certificate` (khi có `GEMINI_API_KEY`), rồi trả phản hồi chuyển hướng về trang đăng nhập ngay cho người dùng.
- Bước 15–19: Sau khi phản hồi HTTP hoàn tất, tác vụ hậu xử lý gọi `GeminiOcrService::extractCertificateInfo` gửi ảnh mã hóa base64 kèm prompt yêu cầu trả JSON tới Google Gemini API (timeout 25 giây). Chuỗi JSON chuẩn hóa được lưu vào cột `ocr_text` để làm gợi ý cho quản trị viên; nếu dịch vụ ngoài lỗi, hệ thống chỉ ghi log và không ảnh hưởng hồ sơ đã nộp.

---

#### 2) Luồng học viên đăng ký khóa học (Transaction + `lockForUpdate`) và gia sư xác nhận đơn

> [Chèn Hình 2.27: Biểu đồ tuần tự luồng đăng ký khóa học và xác nhận đơn ghi danh]

```mermaid
sequenceDiagram
    autonumber
    actor Student as Học viên
    participant StudentUI as Giao diện Khóa học
    participant EnrollCtrl as Api\EnrollmentController
    participant EnrollSvc as EnrollmentService
    participant DB as CSDL (Course, Enrollment, Notification)
    participant NotifySvc as NotificationService
    actor Teacher as Gia sư
    participant TeacherUI as Giao diện Đơn chờ xác nhận

    Note over Student,DB: Giai đoạn 1: Học viên gửi đơn đăng ký khóa học
    Student->>StudentUI: Bấm "Đăng ký khóa học"
    StudentUI->>EnrollCtrl: POST /api/enrollments {course_id}
    EnrollCtrl->>EnrollCtrl: Kiểm tra course_id hợp lệ (UUID, tồn tại)
    EnrollCtrl->>EnrollSvc: enroll(student, course)
    EnrollSvc->>DB: BEGIN TRANSACTION
    EnrollSvc->>DB: SELECT * FROM courses WHERE id = ? FOR UPDATE
    EnrollSvc->>DB: Kiểm tra tồn tại Enrollment (pending_confirmation/active/completed)
    EnrollSvc->>DB: Kiểm tra Course::isOpenForEnrollment() (published, chưa bắt đầu, còn chỗ, canTeach)

    alt Đã đăng ký hoặc khóa không mở / hết chỗ
        EnrollSvc-->>DB: ROLLBACK
        EnrollSvc-->>EnrollCtrl: Ném HttpException 409
        EnrollCtrl-->>StudentUI: 409 Conflict
        StudentUI-->>Student: Hiển thị lý do không thể đăng ký
    else Hợp lệ
        EnrollSvc->>DB: INSERT enrollments (status = pending_confirmation)
        EnrollSvc->>DB: COMMIT
        EnrollSvc-->>EnrollCtrl: Trả đối tượng Enrollment
        EnrollCtrl->>NotifySvc: notify(teacher, teacher.enrollment_pending)
        NotifySvc->>DB: INSERT notifications
        EnrollCtrl-->>StudentUI: 201 Created (dữ liệu đơn đăng ký)
        StudentUI-->>Student: Hiển thị trạng thái "Chờ gia sư xác nhận"
    end

    Note over Teacher,DB: Giai đoạn 2: Gia sư xác nhận đơn đăng ký
    Teacher->>TeacherUI: Xem danh sách đơn chờ và bấm "Xác nhận"
    TeacherUI->>EnrollCtrl: POST /api/enrollments/{id}/confirm
    EnrollCtrl->>EnrollCtrl: authorizeTeacher() kiểm tra chủ khóa học
    EnrollCtrl->>EnrollSvc: confirm(enrollment)
    EnrollSvc->>DB: BEGIN TRANSACTION
    EnrollSvc->>DB: SELECT * FROM enrollments WHERE id = ? FOR UPDATE
    EnrollSvc->>DB: Kiểm tra status == pending_confirmation và !course.hasStarted()

    alt Đơn đã xử lý hoặc khóa đã bắt đầu
        EnrollSvc-->>DB: ROLLBACK
        EnrollSvc-->>EnrollCtrl: Ném HttpException 409
        EnrollCtrl-->>TeacherUI: 409 Conflict
        TeacherUI-->>Teacher: Hiển thị thông báo không thể xác nhận
    else Hợp lệ
        EnrollSvc->>DB: UPDATE enrollments SET status = active, confirmed_at = NOW()
        EnrollSvc->>DB: COMMIT
        EnrollSvc-->>EnrollCtrl: Trả Enrollment đã cập nhật
        EnrollCtrl->>NotifySvc: notify(student, student.enrollment_confirmed)
        NotifySvc->>DB: INSERT notifications
        EnrollCtrl-->>TeacherUI: 200 OK
        TeacherUI-->>Teacher: Cập nhật trạng thái học viên sang "Đang học"
    end
```

*Giải thích từng bước xử lý:*
- Giai đoạn 1 (Bước 1–13): Khi học viên gửi `POST /api/enrollments`, `EnrollmentService::enroll` mở giao dịch và đặt khóa ghi `lockForUpdate()` trên dòng `courses` tương ứng. Nhờ cơ chế khóa dòng này, nếu nhiều học viên cùng đăng ký suất cuối cùng của khóa, các yêu cầu được xử lý tuần tự và không vượt quá `max_students`. Nếu khóa còn chỗ, chưa bắt đầu và học viên chưa đăng ký trước đó, bản ghi `enrollments` mới được tạo với `status = pending_confirmation`, đồng thời gửi thông báo cho gia sư.
- Giai đoạn 2 (Bước 14–25): Gia sư truy cập danh sách đơn chờ và gửi `POST /api/enrollments/{id}/confirm`. `EnrollmentController::confirm` xác minh quyền chủ khóa học rồi ủy quyền cho `EnrollmentService::confirm`. Trong giao dịch có `lockForUpdate()` trên `enrollments`, hệ thống kiểm tra đơn chưa bị xử lý trước đó (tránh xung đột với bấm đúp hoặc tác vụ định kỳ `rejectStalePending`) và khóa chưa đến giờ buổi đầu tiên, sau đó chuyển đơn sang `active`, ghi `confirmed_at` và gửi thông báo cho học viên.

---

#### 3) Luồng gia sư bắt đầu buổi học, học viên tham gia phòng LiveKit và chốt kết quả buổi học

> [Chèn Hình 2.28: Biểu đồ tuần tự luồng mở phòng, tham gia và kết thúc buổi học trực tuyến LiveKit]

```mermaid
sequenceDiagram
    autonumber
    actor Teacher as Gia sư
    actor Student as Học viên
    participant LiveUI as Giao diện Phòng Live
    participant SessCtrl as Api\CourseSessionController
    participant LiveSvc as LiveSessionService
    participant CourseSessSvc as CourseSessionService
    participant LiveKitSvc as LiveKitService
    participant DB as CSDL (CourseSession, LiveSession, Course, Enrollment)
    participant LiveKit as LiveKit Cloud & S3

    Note over Teacher,LiveKit: Giai đoạn 1: Gia sư bắt đầu buổi live
    Teacher->>LiveUI: Bấm "Bắt đầu buổi live"
    LiveUI->>SessCtrl: POST /api/course-sessions/{session}/start-live
    SessCtrl->>SessCtrl: authorizeTeacher() & liveKit.ensureConfigured()
    SessCtrl->>LiveSvc: start(session)
    LiveSvc->>DB: BEGIN TRANSACTION & lockForUpdate(course_sessions)
    LiveSvc->>DB: Kiểm tra status=scheduled, khung giờ [open_before, missed_buffer]
    LiveSvc->>DB: INSERT live_sessions (room_id=UUID, started_at=NOW) hoặc trả phiên đang mở
    LiveSvc->>DB: COMMIT
    LiveSvc->>LiveKitSvc: createRoom(room_id) & startRoomCompositeEgress(room_id)
    LiveKitSvc->>LiveKit: Twirp CreateRoom / StartRoomCompositeEgress (xuất S3)
    LiveKit-->>LiveKitSvc: Thông tin phòng & egress_id
    LiveSvc->>DB: Cập nhật live_sessions.egress_id (nếu có)
    LiveSvc-->>SessCtrl: Trả LiveSession (cờ wasRecentlyCreated)
    SessCtrl->>LiveKitSvc: participantToken(teacher.email, room_id, full_name)
    alt Lần mở phòng đầu tiên (wasRecentlyCreated = true)
        SessCtrl->>DB: Tạo Notification student.live_started cho học viên active
    end
    SessCtrl-->>LiveUI: 200 OK {room_id, livekit_host, livekit_token}
    LiveUI->>LiveKit: Kết nối WebRTC bằng JWT token

    Note over Student,LiveKit: Giai đoạn 2: Học viên tham gia phòng học
    Student->>LiveUI: Bấm "Vào phòng học"
    LiveUI->>SessCtrl: POST /api/course-sessions/{session}/join
    SessCtrl->>DB: Kiểm tra Enrollment (status=active) & LiveSession.isOpen()
    alt Hợp lệ
        SessCtrl->>LiveKitSvc: participantToken(student.email, room_id, full_name)
        SessCtrl-->>LiveUI: 200 OK {room_id, livekit_host, livekit_token}
        LiveUI->>LiveKit: Kết nối WebRTC vào cùng phòng room_id
    else Không đủ quyền hoặc phòng chưa mở
        SessCtrl-->>LiveUI: 403 Forbidden hoặc 409 Conflict
    end

    Note over Teacher,LiveKit: Giai đoạn 3: Kết thúc buổi học và chốt trạng thái
    Teacher->>LiveUI: Bấm "Kết thúc buổi live"
    LiveUI->>SessCtrl: POST /api/course-sessions/{session}/end-live
    SessCtrl->>LiveSvc: end(session)
    LiveSvc->>DB: BEGIN TRANSACTION & lockForUpdate(live_sessions)
    LiveSvc->>DB: Ghi ended_at (chặn trần auto_close_minutes) & tính duration_minutes
    LiveSvc->>DB: COMMIT
    LiveSvc->>LiveKitSvc: stopEgress(egress_id) (nếu có)
    LiveKitSvc->>LiveKit: Twirp StopEgress
    LiveSvc->>LiveSvc: settle(session) — đối chiếu duration_minutes >= min_session_minutes
    alt Đủ thời lượng hợp lệ
        LiveSvc->>CourseSessSvc: completeSession(session)
        CourseSessSvc->>DB: Cập nhật course_sessions.status = completed; đóng khóa nếu hết buổi
    else Không đủ thời lượng
        LiveSvc->>CourseSessSvc: markMissed(session)
        CourseSessSvc->>DB: Cập nhật status = missed, tăng missed_session_count; kiểm tra abandon_threshold
    end
    LiveSvc->>LiveKitSvc: deleteRoom(room_id)
    LiveKitSvc->>LiveKit: Twirp DeleteRoom
    LiveSvc->>DB: Lưu recording_url (hoặc nhận qua Webhook egress_ended) & thông báo học viên
    LiveSvc-->>SessCtrl: Trả CourseSession đã chốt
    SessCtrl-->>LiveUI: 200 OK (trạng thái buổi học mới)
```

*Giải thích từng bước xử lý:*
- Giai đoạn 1 (Bước 1–16): Gia sư gửi yêu cầu mở phòng đến `CourseSessionController::startLive`. `LiveSessionService::start` khóa bản ghi `course_sessions` trong transaction để đảm bảo trong trường hợp gọi đồng thời chỉ có đúng một tiến trình tạo bản ghi `live_sessions`. Các lệnh gọi HTTP tới LiveKit (`CreateRoom`, `StartRoomCompositeEgress`) được đặt ngoài transaction để không giữ khóa cơ sở dữ liệu. Hệ thống cấp JWT token HS256 với `identity = email` của gia sư và chỉ gửi thông báo `student.live_started` cho học viên khi `wasRecentlyCreated` là đúng.
- Giai đoạn 2 (Bước 17–23): Học viên bấm vào phòng (`POST /api/course-sessions/{session}/join`). Controller xác minh học viên có ghi danh `active` thuộc đúng khóa và phòng đang mở (`started_at != null`, `ended_at == null`), sau đó cấp JWT token hai chiều gắn với `identity = email` của học viên để kết nối WebRTC trực tiếp tới LiveKit Cloud.
- Giai đoạn 3 (Bước 24–38): Khi gia sư bấm kết thúc (hoặc webhook `room_finished` / scheduler kích hoạt), `LiveSessionService::end` khóa bản ghi `live_sessions` để ghi `ended_at` và `duration_minutes` một cách nguyên tử, ngăn xung đột khi bấm đúp hoặc trùng lịch scheduler. Sau khi commit, hệ thống dừng Egress, gọi `settle()` để rẽ nhánh sang `CourseSessionService::completeSession` (đủ `min_session_minutes`) hoặc `markMissed` (thiếu thời lượng, cộng dồn số buổi bỏ lỡ và kiểm tra ngưỡng nghỉ ngang `abandon_threshold`), xóa phòng trên LiveKit và cập nhật đường dẫn bản ghi `recording_url` (trực tiếp hoặc thông qua `LiveKitWebhookController` khi sự kiện `egress_ended` hoàn tất).
