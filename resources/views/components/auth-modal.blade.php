{{--
  Auth Modal dùng chung cho Đăng nhập / Đăng ký.
  - Mở từ bất kỳ page nào qua window.openAuthModal('login' | 'register') (xem public/js/auth-modal.js).
  - Form action trỏ thẳng vào các route session hiện có (login.attempt, register.store) —
    KHÔNG tạo API/authentication mới. JS chỉ chặn submit mặc định và gửi bằng fetch()
    kèm header Accept: application/json để nhận lỗi validation dạng JSON thay vì redirect trang.
  - Include component này ở layouts/app.blade.php, TRỪ khi đang ở chính trang /login, /register
    (tránh trùng id/name input với form gốc của 2 trang đó).
--}}
@php
  $amPresetRole = in_array(request()->query('role'), ['student', 'teacher'], true) ? request()->query('role') : 'student';
@endphp
<div class="auth-modal-overlay" id="auth-modal-overlay" hidden>
  <div class="auth-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="auth-modal-title-login">
    <button type="button" class="auth-modal__close" data-auth-close aria-label="Đóng">&times;</button>

    {{-- ============== PANEL: ĐĂNG NHẬP ============== --}}
    <div class="auth-modal__panel" data-auth-panel="login">
      <h2 class="auth-card__title" id="auth-modal-title-login">Đăng nhập</h2>
      <p class="auth-card__subtitle">Chào mừng bạn quay lại GiaSuKetNoi.</p>

      <form method="POST" action="{{ route('login.attempt') }}" class="auth-form" id="auth-modal-login-form">
        @csrf
        <div class="alert error-summary" role="alert" data-error-summary hidden>
          <span class="alert__icon alert__icon--danger" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
          </span>
          <div>
            <p class="alert__title">Vui lòng kiểm tra lại thông tin bên dưới</p>
            <ul class="error-summary__list"></ul>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="am-login-email">Email</label>
          <input id="am-login-email" name="email" type="email" class="form-input" placeholder="ban@email.com" required autocomplete="email">
          <span class="form-error" data-error-for="email" hidden></span>
        </div>

        <div class="form-group">
          <label class="form-label" for="am-login-pass">Mật khẩu</label>
          <input id="am-login-pass" name="password" type="password" class="form-input" placeholder="••••••••" required autocomplete="current-password">
          <span class="form-hint"><a href="{{ route('password.request') }}">Quên mật khẩu?</a></span>
          <span class="form-error" data-error-for="password" hidden></span>
        </div>

        <div class="form-actions form-actions--solo">
          <button type="submit" class="btn btn--primary btn--block">Đăng nhập</button>
        </div>
      </form>

      <p class="auth-switch">Chưa có tài khoản? <a href="{{ route('register') }}" class="link-underline" data-auth-switch="register">Đăng ký</a></p>
    </div>

    {{-- ============== PANEL: ĐĂNG KÝ ============== --}}
    <div class="auth-modal__panel" data-auth-panel="register" hidden>
      <h2 class="auth-card__title" id="auth-modal-title-register">Tạo tài khoản</h2>

      <form method="POST" action="{{ route('register.store') }}" class="auth-form" id="auth-modal-register-form" enctype="multipart/form-data">
        @csrf
        <div class="alert error-summary" role="alert" data-error-summary hidden>
          <span class="alert__icon alert__icon--danger" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
          </span>
          <div>
            <p class="alert__title">Vui lòng kiểm tra lại thông tin bên dưới</p>
            <ul class="error-summary__list"></ul>
          </div>
        </div>

        <div class="form-group">
          <span class="form-label" id="am-role-label">Bạn đăng ký với vai trò</span>
          <div class="role-picker role-picker--compact" role="radiogroup" aria-labelledby="am-role-label">
            <label class="role-option" data-role-option="student">
              <input type="radio" name="role" value="student" class="sr-only" @checked($amPresetRole === 'student')>
              <span class="role-option__title">Học sinh</span>
              <span class="role-option__desc">Tìm gia sư, học khóa online</span>
            </label>
            <label class="role-option" data-role-option="teacher">
              <input type="radio" name="role" value="teacher" class="sr-only" @checked($amPresetRole === 'teacher')>
              <span class="role-option__title">Gia sư</span>
              <span class="role-option__desc">Tạo khóa học, dạy livestream</span>
            </label>
          </div>
          <span class="form-hint" data-teacher-note hidden>Gia sư cần chờ Admin duyệt hồ sơ trước khi mở khóa học. Điền thêm thông tin hồ sơ bên dưới.</span>
        </div>

        <div class="form-group">
          <label class="form-label" for="am-reg-name">Họ và tên</label>
          <input id="am-reg-name" name="full_name" type="text" class="form-input" placeholder="Nguyễn Văn A" autocomplete="name" required>
          <span class="form-error" data-error-for="full_name" hidden></span>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label class="form-label" for="am-reg-email">Email</label>
            <input id="am-reg-email" name="email" type="email" class="form-input" placeholder="ban@email.com" autocomplete="email" required>
            <span class="form-error" data-error-for="email" hidden></span>
          </div>
          <div class="form-group">
            <label class="form-label" for="am-reg-phone">Số điện thoại <span class="form-label__optional">(không bắt buộc)</span></label>
            <input id="am-reg-phone" name="phone" type="tel" class="form-input" placeholder="09xx xxx xxx" autocomplete="tel">
            <span class="form-error" data-error-for="phone" hidden></span>
          </div>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label class="form-label" for="am-reg-pass">Mật khẩu</label>
            <input id="am-reg-pass" name="password" type="password" class="form-input" placeholder="Tối thiểu 8 ký tự" autocomplete="new-password" required minlength="8">
            <span class="form-error" data-error-for="password" hidden></span>
          </div>
          <div class="form-group">
            <label class="form-label" for="am-reg-pass-confirm">Nhập lại mật khẩu</label>
            <input id="am-reg-pass-confirm" name="password_confirmation" type="password" class="form-input" placeholder="Nhập lại mật khẩu" autocomplete="new-password" required minlength="8">
            <span class="form-error" data-error-for="password_confirmation" hidden></span>
          </div>
        </div>

        @include('auth.partials.teacher-fields', ['p' => 'am-reg'])

        <div class="form-group form-group--tight">
          <div class="checkbox-row">
            <input type="checkbox" id="am-reg-terms" name="terms" value="1" aria-describedby="am-reg-terms-error">
            <label for="am-reg-terms" class="text-sm text-secondary">Tôi đồng ý với <a href="{{ route('legal.terms') }}" class="link-underline" data-legal-open="terms" target="_blank" rel="noopener">Điều khoản dịch vụ</a> và <a href="{{ route('legal.privacy') }}" class="link-underline" data-legal-open="privacy" target="_blank" rel="noopener">Chính sách bảo mật</a></label>
          </div>
          <span class="form-error" id="am-reg-terms-error" data-error-for="terms" hidden></span>
        </div>

        <div class="form-actions form-actions--solo">
          <button type="submit" class="btn btn--primary btn--block">Tạo tài khoản</button>
        </div>
      </form>

      <p class="auth-switch">Đã có tài khoản? <a href="{{ route('login') }}" class="link-underline" data-auth-switch="login">Đăng nhập</a></p>
    </div>
  </div>
</div>