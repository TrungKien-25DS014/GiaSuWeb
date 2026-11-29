@extends('layouts.app')
@section('title', 'Đăng ký | GiaSuWeb')
@section('main-class', 'main-content main-content--auth')
@section('content')
<div class="container">
  <article class="card auth-card auth-card--wide">
    <div class="card__body" id="auth-alert-zone">
      <div style="text-align: center; margin-bottom: var(--space-xl);">
        <span class="brand-logo__mark" style="margin: 0 auto var(--space-md); width: 44px; height: 44px; font-size: 18px;" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1-2.5-2.5Z"/>
            <path d="M6 6h10"/>
            <path d="M6 10h7"/>
          </svg>
        </span>
        <h1 class="auth-card__title">Tạo tài khoản mới</h1>
        <p class="auth-card__subtitle">Bắt đầu hành trình học tập và giảng dạy cùng GiaSuWeb.</p>
      </div>

      <form id="form-register" method="POST" action="{{ route('register.store') }}" class="auth-form" enctype="multipart/form-data">
        @csrf
        <div class="alert danger" role="alert" id="reg-error-summary" @if(!$errors->any()) hidden @endif>
          <span class="alert__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
          </span>
          <div>
            <p class="alert__title">Vui lòng kiểm tra lại thông tin bên dưới</p>
            <ul class="error-summary__list" id="reg-error-list">
              @foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach
            </ul>
          </div>
        </div>

        <div class="form-group">
          <span class="form-label" id="role-label">Chọn vai trò của bạn</span>
          <div class="role-picker role-picker--compact" role="radiogroup" aria-labelledby="role-label">
            <label class="role-option" id="role-option-student">
              <input type="radio" name="role" value="student" class="sr-only" @checked(old('role', $presetRole) === 'student')>
              <span class="role-option__title">Học sinh</span>
              <span class="role-option__desc">Tìm kiếm gia sư, tham gia lớp trực tuyến</span>
            </label>
            <label class="role-option" id="role-option-teacher">
              <input type="radio" name="role" value="teacher" class="sr-only" @checked(old('role', $presetRole) === 'teacher')>
              <span class="role-option__title">Gia sư</span>
              <span class="role-option__desc">Mở khóa học, giảng dạy qua livestream</span>
            </label>
          </div>
          <span class="form-hint" id="teacher-note" hidden style="margin-top: var(--space-xs); color: var(--color-primary-deep);">
            * Hồ sơ gia sư sẽ được Admin duyệt trước khi xuất bản khóa học công khai.
          </span>
        </div>

        <div class="form-group">
          <label class="form-label" for="reg-name">Họ và tên</label>
          <input id="reg-name" name="full_name" type="text" class="form-input{{ $errors->has('full_name') ? ' form-input--error' : '' }}" value="{{ old('full_name') }}" placeholder="Nguyễn Văn A" autocomplete="name" required>
          @error('full_name')<span class="form-error" id="reg-name-error"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg> {{ $message }}</span>@enderror
        </div>

        <div class="form-row">
          <div class="form-group">
            <label class="form-label" for="reg-email">Email</label>
            <input id="reg-email" name="email" type="email" class="form-input{{ $errors->has('email') ? ' form-input--error' : '' }}" value="{{ old('email') }}" placeholder="ban@email.com" autocomplete="email" required>
            @error('email')<span class="form-error" id="reg-email-error"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg> {{ $message }}</span>@enderror
          </div>
          <div class="form-group">
            <label class="form-label" for="reg-phone">Số điện thoại <span class="form-label__optional">(không bắt buộc)</span></label>
            <input id="reg-phone" name="phone" type="tel" class="form-input{{ $errors->has('phone') ? ' form-input--error' : '' }}" value="{{ old('phone') }}" placeholder="09xx xxx xxx" autocomplete="tel">
            @error('phone')<span class="form-error" id="reg-phone-error"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg> {{ $message }}</span>@enderror
          </div>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label class="form-label" for="reg-pass">Mật khẩu</label>
            <input id="reg-pass" name="password" type="password" class="form-input{{ $errors->has('password') ? ' form-input--error' : '' }}" placeholder="Tối thiểu 8 ký tự" autocomplete="new-password" required minlength="8">
            @error('password')<span class="form-error" id="reg-pass-error"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg> {{ $message }}</span>@enderror
          </div>
          <div class="form-group">
            <label class="form-label" for="reg-pass-confirm">Xác nhận mật khẩu</label>
            <input id="reg-pass-confirm" name="password_confirmation" type="password" class="form-input" placeholder="Nhập lại mật khẩu" autocomplete="new-password" required minlength="8">
            <span class="form-error" id="reg-pass-confirm-error" hidden></span>
          </div>
        </div>

        @include('auth.partials.teacher-fields', ['p' => 'reg'])

        <div class="form-group form-group--tight">
          <div class="checkbox-row">
            <input type="checkbox" id="reg-terms" name="terms" value="1" aria-describedby="reg-terms-error" @checked(old('terms'))>
            <label for="reg-terms" class="text-sm text-secondary">Tôi đồng ý với <a href="{{ route('legal.terms') }}" class="link-underline" data-legal-open="terms" target="_blank" rel="noopener">Điều khoản dịch vụ</a> và <a href="{{ route('legal.privacy') }}" class="link-underline" data-legal-open="privacy" target="_blank" rel="noopener">Chính sách bảo mật</a></label>
          </div>
          <span class="form-error" id="reg-terms-error" @error('terms') @else hidden @enderror>
            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            Bạn cần đồng ý điều khoản để tiếp tục
          </span>
        </div>

        <div class="form-actions form-actions--solo" style="margin-top: var(--space-md);">
          <button type="submit" class="btn btn--primary btn--block" id="btn-register">Tạo tài khoản</button>
        </div>
      </form>

      <p class="auth-switch">Đã có tài khoản? <a href="{{ route('login') }}" class="link-underline">Đăng nhập ngay</a></p>
    </div>
  </article>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/register.js') }}"></script>
@endpush
