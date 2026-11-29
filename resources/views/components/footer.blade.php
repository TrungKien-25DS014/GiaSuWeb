@php $footRole = auth()->user()?->role; @endphp
<footer class="site-footer">
  @if(($footRole === null || $footRole === 'student') && !request()->routeIs('login', 'register', 'password.*'))
  <div class="container site-footer__top">
    <div>
      @include('components.header', ['inverse' => false])
      <p class="site-footer__brand-desc">
        Nền tảng kết nối học sinh với gia sư chất lượng cao thông qua các khóa học trực tuyến và bản đồ thời gian thực.
      </p>
    </div>
    <nav aria-label="Khám phá">
      <h3 class="site-footer__heading">Khám phá</h3>
      <a href="{{ route('tutors.index') }}" class="site-footer__link">Danh sách gia sư</a>
      <a href="{{ route('community') }}" class="site-footer__link">Cộng đồng học tập</a>
      <a href="{{ route('achievements') }}" class="site-footer__link">Bảng thành tích</a>
    </nav>
    <nav aria-label="Tài khoản">
      <h3 class="site-footer__heading">Tài khoản</h3>
      @guest
        <a href="{{ route('login') }}" class="site-footer__link" data-auth-modal="login">Đăng nhập</a>
        <a href="{{ route('register') }}" class="site-footer__link" data-auth-modal="register" data-auth-role="student">Học sinh đăng ký</a>
        <a href="{{ route('register', ['role' => 'teacher']) }}" class="site-footer__link" data-auth-modal="register" data-auth-role="teacher">Trở thành gia sư</a>
      @else
        <a href="{{ route('student.dashboard') }}" class="site-footer__link">Bảng điều khiển</a>
        <a href="{{ route('student.courses') }}" class="site-footer__link">Khóa học của tôi</a>
      @endguest
    </nav>
    <nav aria-label="Hỗ trợ">
      <h3 class="site-footer__heading">Hỗ trợ &amp; Pháp lý</h3>
      <a href="#" class="site-footer__link">Trung tâm hỗ trợ</a>
      <a href="{{ route('legal.terms') }}" class="site-footer__link" data-legal-open="terms">Điều khoản dịch vụ</a>
      <a href="{{ route('legal.privacy') }}" class="site-footer__link" data-legal-open="privacy">Chính sách bảo mật</a>
    </nav>
  </div>
  @endif
  <div class="container site-footer__bottom">
    <span>&copy; {{ date('Y') }} GiaSuWeb. Nền tảng học trực tuyến &amp; kết nối gia sư.</span>
    <span>
      @if($footRole === 'teacher') Khu vực dành cho Gia sư
      @elseif($footRole === 'admin') Khu vực Quản trị viên
      @else Nền tảng bản đồ OpenStreetMap
      @endif
    </span>
  </div>
</footer>
