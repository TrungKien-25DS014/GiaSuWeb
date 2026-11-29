{{-- NGUỒN DUY NHẤT của "Chính sách bảo mật". Dùng cho trang /privacy và modal. Nội dung bám đúng cách hệ thống xử lý dữ liệu. --}}
@php
  $legal = config('giasu.legal');
  $ph = fn ($value, string $label) => $value ? e($value) : '<mark class="legal-ph">['.$label.']</mark>';
@endphp
<p class="legal-note">GiaSuWeb là sản phẩm phục vụ học tập (đồ án học phần). Hiệu lực từ: {!! $ph($legal['effective_date'], 'NGÀY HIỆU LỰC') !!}.</p>

<nav class="legal-toc" aria-label="Mục lục">
  <ol>
    <li><a href="#privacy-1">Đơn vị phụ trách</a></li>
    <li><a href="#privacy-2">Dữ liệu chúng tôi thu thập</a></li>
    <li><a href="#privacy-3">Mục đích sử dụng</a></li>
    <li><a href="#privacy-4">Lưu trữ và bảo mật</a></li>
    <li><a href="#privacy-5">Bên thứ ba tham gia xử lý</a></li>
    <li><a href="#privacy-6">Thời gian lưu</a></li>
    <li><a href="#privacy-7">Thông tin hiển thị công khai</a></li>
    <li><a href="#privacy-8">Cookie và phiên đăng nhập</a></li>
    <li><a href="#privacy-9">Quyền của bạn</a></li>
    <li><a href="#privacy-10">Thay đổi chính sách và liên hệ</a></li>
  </ol>
</nav>

<section aria-labelledby="privacy-1"><h2 id="privacy-1" tabindex="-1">1. Đơn vị phụ trách</h2>
  <p>Dữ liệu trên GiaSuWeb do {!! $ph($legal['entity'], 'TÊN ĐƠN VỊ') !!} quản lý. Liên hệ về dữ liệu cá nhân: {!! $ph($legal['contact_email'], 'EMAIL LIÊN HỆ') !!}.</p>
</section>

<section aria-labelledby="privacy-2"><h2 id="privacy-2" tabindex="-1">2. Dữ liệu chúng tôi thu thập</h2>
  <ul>
    <li><strong>Tài khoản:</strong> họ tên, email, mật khẩu (lưu ở dạng băm, không lưu bản gốc), số điện thoại và năm sinh nếu bạn cung cấp, ảnh đại diện nếu có, thời điểm hoạt động gần nhất (để hiển thị trạng thái trực tuyến).</li>
    <li><strong>Hồ sơ gia sư:</strong> giới thiệu bản thân, kinh nghiệm, môn dạy; giấy tờ do gia sư tải lên (CCCD/CMND, bằng cấp, chứng chỉ, ảnh CV); vị trí (tọa độ) khi gia sư dùng tính năng bản đồ.</li>
    <li><strong>Học tập:</strong> đăng ký khóa học, lịch và kết quả các buổi học, đánh giá sao và nhận xét, bản ghi hình buổi học (nếu được bật).</li>
    <li><strong>Cộng đồng:</strong> bài viết, bình luận, lượt thích, thành tích và ảnh minh chứng bạn gửi lên.</li>
    <li><strong>Thông báo</strong> trong hệ thống và email hệ thống gửi tới địa chỉ email của bạn (ví dụ đặt lại mật khẩu, thông báo hồ sơ gia sư được duyệt).</li>
  </ul>
</section>

<section aria-labelledby="privacy-3"><h2 id="privacy-3" tabindex="-1">3. Mục đích sử dụng</h2>
  <ul>
    <li>Tạo và quản lý tài khoản, đăng nhập, khôi phục mật khẩu.</li>
    <li>Kiểm duyệt hồ sơ gia sư và giấy tờ; vận hành khóa học và buổi học trực tuyến.</li>
    <li>Hiển thị danh sách gia sư, bản đồ, đánh giá; vận hành cộng đồng và thành tích.</li>
    <li>Gửi thông báo và email liên quan đến tài khoản của bạn.</li>
  </ul>
</section>

<section aria-labelledby="privacy-4"><h2 id="privacy-4" tabindex="-1">4. Lưu trữ và bảo mật</h2>
  <ul>
    <li>Giấy tờ của gia sư được lưu ở <strong>khu vực riêng tư</strong> của máy chủ, không truy cập công khai. Chỉ chủ hồ sơ và quản trị viên xem được, qua liên kết có chữ ký chỉ có hiệu lực trong 30 phút.</li>
    <li>Mật khẩu được băm. Email, số điện thoại và năm sinh không hiển thị công khai trên các trang của nền tảng.</li>
    <li>Ảnh banner và ảnh bìa khóa học là nội dung công khai.</li>
  </ul>
</section>

<section aria-labelledby="privacy-5"><h2 id="privacy-5" tabindex="-1">5. Bên thứ ba tham gia xử lý</h2>
  <ul>
    <li><strong>LiveKit:</strong> cung cấp kết nối cho buổi học trực tuyến.</li>
    <li><strong>Google Gemini:</strong> chỉ khi chức năng đọc ảnh (OCR) được bật; ảnh chứng chỉ gia sư có thể được gửi để gợi ý nội dung cho quản trị viên. Kết quả chỉ là gợi ý, do quản trị viên xác nhận.</li>
    <li><strong>Amazon S3:</strong> chỉ khi tính năng lưu bản ghi hình được bật; bản ghi hình được lưu tại đây cho tới khi khóa học kết thúc.</li>
    <li><strong>Dịch vụ gửi email</strong> do đơn vị vận hành cấu hình, dùng để gửi email hệ thống tới bạn.</li>
  </ul>
</section>

<section aria-labelledby="privacy-6"><h2 id="privacy-6" tabindex="-1">6. Thời gian lưu</h2>
  <ul>
    <li>Dữ liệu được lưu trong thời gian tài khoản còn tồn tại.</li>
    <li>Bản ghi hình buổi học bị xóa khi khóa học kết thúc.</li>
    <li>Khi tài khoản bị quản trị viên xóa, dữ liệu liên quan và các file đi kèm (giấy tờ, tài liệu khóa học, ảnh minh chứng) cũng bị xóa.</li>
  </ul>
</section>

<section aria-labelledby="privacy-7"><h2 id="privacy-7" tabindex="-1">7. Thông tin hiển thị công khai</h2>
  <ul>
    <li>Gia sư đã được duyệt hiển thị họ tên, giới thiệu, môn dạy, đánh giá, số học sinh đã dạy, và dòng tóm tắt chứng chỉ đã được quản trị viên xác nhận. Ảnh giấy tờ gốc không bao giờ công khai.</li>
    <li>Vị trí gia sư trên bản đồ chỉ hiện khi có tọa độ do gia sư cập nhật; có thể giới hạn chỉ hiện khi gia sư đang trực tuyến.</li>
    <li>Bài viết, bình luận và thành tích đã được duyệt hiển thị kèm tên người đăng.</li>
  </ul>
</section>

<section aria-labelledby="privacy-8"><h2 id="privacy-8" tabindex="-1">8. Cookie và phiên đăng nhập</h2>
  <p>Chúng tôi dùng cookie phiên để duy trì đăng nhập và bảo vệ các biểu mẫu khỏi giả mạo yêu cầu (CSRF). Nếu bạn chọn ghi nhớ đăng nhập, một cookie ghi nhớ sẽ được lưu thêm.</p>
</section>

<section aria-labelledby="privacy-9"><h2 id="privacy-9" tabindex="-1">9. Quyền của bạn</h2>
  <ul>
    <li>Xem và cập nhật thông tin cá nhân trong trang hồ sơ của bạn.</li>
    <li>Đổi mật khẩu, hoặc đặt lại mật khẩu qua email nếu quên.</li>
    <li>Yêu cầu chỉnh sửa hoặc xóa dữ liệu bằng cách liên hệ {!! $ph($legal['contact_email'], 'EMAIL LIÊN HỆ') !!}.</li>
  </ul>
</section>

<section aria-labelledby="privacy-10"><h2 id="privacy-10" tabindex="-1">10. Thay đổi chính sách và liên hệ</h2>
  <p>Chính sách có thể được cập nhật; phiên bản mới có hiệu lực kể từ ngày đăng trên trang này. Mọi thắc mắc, vui lòng liên hệ: {!! $ph($legal['contact_email'], 'EMAIL LIÊN HỆ') !!}.</p>
</section>
