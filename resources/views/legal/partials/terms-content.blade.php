{{-- NGUỒN DUY NHẤT của "Điều khoản dịch vụ". Dùng cho trang /terms và modal. Nội dung bám đúng chức năng thật của hệ thống. --}}
@php
  $legal = config('giasu.legal');
  $ph = fn ($value, string $label) => $value ? e($value) : '<mark class="legal-ph">['.$label.']</mark>';
  $cfg = fn (string $key, $default) => (int) \App\Models\SystemConfig::getValue($key, $default);
  $abandon = $cfg('abandon_threshold', 3); $minSession = $cfg('min_session_minutes', 120);
  $susMin = $cfg('suspension_min_days', 30); $susMax = $cfg('suspension_max_days', 90); $grace = $cfg('material_access_grace_months', 2);
@endphp
<p class="legal-note">GiaSuWeb là sản phẩm phục vụ học tập (đồ án học phần). Hiệu lực từ: {!! $ph($legal['effective_date'], 'NGÀY HIỆU LỰC') !!}.</p>

<nav class="legal-toc" aria-label="Mục lục">
  <ol>
    <li><a href="#terms-1">Giới thiệu và phạm vi</a></li>
    <li><a href="#terms-2">Tài khoản và vai trò</a></li>
    <li><a href="#terms-3">Trách nhiệm của học sinh</a></li>
    <li><a href="#terms-4">Trách nhiệm của gia sư và kiểm duyệt hồ sơ</a></li>
    <li><a href="#terms-5">Vai trò của quản trị viên</a></li>
    <li><a href="#terms-6">Buổi học trực tuyến và ghi hình</a></li>
    <li><a href="#terms-7">Đánh giá, nghỉ ngang và khóa tài khoản gia sư</a></li>
    <li><a href="#terms-8">Cộng đồng và thành tích</a></li>
    <li><a href="#terms-9">Thanh toán</a></li>
    <li><a href="#terms-10">Hành vi không được phép</a></li>
    <li><a href="#terms-11">Giới hạn trách nhiệm</a></li>
    <li><a href="#terms-12">Thay đổi điều khoản và liên hệ</a></li>
  </ol>
</nav>

<section aria-labelledby="terms-1"><h2 id="terms-1" tabindex="-1">1. Giới thiệu và phạm vi</h2>
  <p>GiaSuWeb là nền tảng kết nối học sinh với gia sư thông qua các khóa học trực tuyến. Khi tạo tài khoản hoặc sử dụng nền tảng, bạn đồng ý với các điều khoản dưới đây. Nền tảng được vận hành bởi {!! $ph($legal['entity'], 'TÊN ĐƠN VỊ') !!}.</p>
</section>

<section aria-labelledby="terms-2"><h2 id="terms-2" tabindex="-1">2. Tài khoản và vai trò</h2>
  <ul>
    <li>Có ba vai trò: <strong>học sinh</strong>, <strong>gia sư</strong> và <strong>quản trị viên (admin)</strong>.</li>
    <li>Học sinh và gia sư tự đăng ký bằng email. Tài khoản admin không đăng ký công khai mà do đơn vị vận hành tạo.</li>
    <li>Bạn cung cấp thông tin chính xác, giữ bí mật mật khẩu và chịu trách nhiệm về hoạt động trong tài khoản của mình.</li>
  </ul>
</section>

<section aria-labelledby="terms-3"><h2 id="terms-3" tabindex="-1">3. Trách nhiệm của học sinh</h2>
  <ul>
    <li>Đăng ký khóa học và tham gia các buổi học trực tuyến đúng lịch.</li>
    <li>Đánh giá gia sư trung thực, dựa trên trải nghiệm học thực tế.</li>
    <li>Tôn trọng gia sư và các học sinh khác trong buổi học và trên cộng đồng.</li>
  </ul>
</section>

<section aria-labelledby="terms-4"><h2 id="terms-4" tabindex="-1">4. Trách nhiệm của gia sư và kiểm duyệt hồ sơ</h2>
  <ul>
    <li>Khi đăng ký, gia sư cung cấp giới thiệu, kinh nghiệm, ảnh CV và có thể kèm bằng cấp, chứng chỉ. Thông tin phải trung thực.</li>
    <li>Hồ sơ và giấy tờ của gia sư phải được <strong>quản trị viên kiểm duyệt</strong>. Chỉ gia sư đã được duyệt mới được đăng ký môn dạy và mở khóa học; hồ sơ có thể bị từ chối.</li>
    <li>Khóa học do gia sư tạo cần được quản trị viên duyệt trước khi hiển thị công khai.</li>
    <li>Gia sư dạy đúng lịch đã đăng ký. Việc bỏ lỡ buổi học có hệ quả nêu ở mục 7.</li>
  </ul>
</section>

<section aria-labelledby="terms-5"><h2 id="terms-5" tabindex="-1">5. Vai trò của quản trị viên</h2>
  <p>Quản trị viên duyệt hồ sơ gia sư, khóa học, bài viết cộng đồng và thành tích; quản lý tài khoản; và có thể tạm khóa hoặc cấm tài khoản vi phạm điều khoản.</p>
</section>

<section aria-labelledby="terms-6"><h2 id="terms-6" tabindex="-1">6. Buổi học trực tuyến và ghi hình</h2>
  <ul>
    <li>Buổi học trực tiếp (live) được thực hiện qua dịch vụ LiveKit.</li>
    <li>Buổi học <strong>có thể được ghi hình</strong> khi hệ thống ghi hình được bật.</li>
    <li>Bản ghi hình <strong>được xóa tự động khi khóa học kết thúc</strong> (bao gồm cả trường hợp khóa bị xem là nghỉ ngang).</li>
    <li>Không tự ý ghi âm, ghi hình hay phát tán nội dung buổi học khi chưa được cho phép.</li>
  </ul>
</section>

<section aria-labelledby="terms-7"><h2 id="terms-7" tabindex="-1">7. Đánh giá, nghỉ ngang và khóa tài khoản gia sư</h2>
  <ul>
    <li><strong>Đánh giá sao:</strong> học sinh chấm từ 1 đến 5 sao sau mỗi buổi học đã kết thúc. Mỗi học sinh chỉ chấm một lần cho mỗi buổi; điểm sao được cộng dồn vào tổng sao của gia sư và không tự reset theo tháng.</li>
    <li><strong>Buổi học hợp lệ:</strong> một buổi live được tính hợp lệ khi kéo dài tối thiểu {{ $minSession }} phút.</li>
    <li><strong>Nghỉ ngang:</strong> nếu số buổi bị bỏ lỡ của một khóa vượt {{ $abandon }} buổi, khóa được xem là nghỉ ngang: khóa bị đóng, các buổi chưa dạy bị hủy và học sinh được tiếp tục xem tài liệu thêm {{ $grace }} tháng.</li>
    <li><strong>Khóa tài khoản gia sư:</strong> cuối mỗi tháng, nếu điểm sao trung bình của gia sư nằm từ 1 đến 2 sao, tài khoản bị tạm khóa từ {{ $susMin }} đến {{ $susMax }} ngày (điểm càng thấp thời gian khóa càng dài). Hết thời hạn, tài khoản được mở khóa tự động.</li>
    <li>Các con số trên là cấu hình hiện hành và có thể được quản trị viên điều chỉnh.</li>
  </ul>
</section>

<section aria-labelledby="terms-8"><h2 id="terms-8" tabindex="-1">8. Cộng đồng và thành tích</h2>
  <ul>
    <li>Bài viết trên cộng đồng và thành tích của học sinh chỉ hiển thị công khai sau khi quản trị viên duyệt.</li>
    <li>Bạn chịu trách nhiệm về nội dung mình đăng; nội dung sai sự thật hoặc vi phạm điều khoản có thể bị từ chối hoặc gỡ.</li>
  </ul>
</section>

<section aria-labelledby="terms-9"><h2 id="terms-9" tabindex="-1">9. Thanh toán</h2>
  <p>Nền tảng <strong>không có chức năng thanh toán</strong>. Nền tảng không thu, không giữ và không chia tiền giữa các bên.</p>
</section>

<section aria-labelledby="terms-10"><h2 id="terms-10" tabindex="-1">10. Hành vi không được phép</h2>
  <ul>
    <li>Cung cấp thông tin hoặc giấy tờ giả mạo; mạo danh người khác.</li>
    <li>Quấy rối, xúc phạm hoặc đăng nội dung trái quy định trên nền tảng.</li>
    <li>Cố ý gây gián đoạn hệ thống hoặc truy cập trái phép vào dữ liệu của người khác.</li>
  </ul>
  <p>Vi phạm có thể dẫn tới việc tạm khóa hoặc cấm tài khoản bởi quản trị viên.</p>
</section>

<section aria-labelledby="terms-11"><h2 id="terms-11" tabindex="-1">11. Giới hạn trách nhiệm</h2>
  <p>Nền tảng là sản phẩm phục vụ học tập và được cung cấp trong trạng thái hiện có. Đơn vị vận hành không bảo đảm dịch vụ luôn liên tục, không có lỗi, và không chịu trách nhiệm về nội dung do người dùng đăng tải hay thỏa thuận riêng giữa học sinh và gia sư ngoài nền tảng.</p>
</section>

<section aria-labelledby="terms-12"><h2 id="terms-12" tabindex="-1">12. Thay đổi điều khoản và liên hệ</h2>
  <p>Điều khoản có thể được cập nhật; phiên bản mới có hiệu lực kể từ ngày được đăng trên trang này. Mọi thắc mắc, vui lòng liên hệ: {!! $ph($legal['contact_email'], 'EMAIL LIÊN HỆ') !!}.</p>
</section>
