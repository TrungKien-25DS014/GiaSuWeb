@extends('layouts.app')
@section('title', 'Đặt lại mật khẩu | GiaSuWeb')
@section('main-class', 'main-content main-content--auth')
@section('content')
<div class="container">
  <article class="card auth-card">
    <div class="card__body">
      <div style="text-align: center; margin-bottom: var(--space-xl);">
        <span class="brand-logo__mark" style="margin: 0 auto var(--space-md); width: 44px; height: 44px; font-size: 18px;" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/>
          </svg>
        </span>
        <h1 class="auth-card__title">Đặt lại mật khẩu</h1>
        <p class="auth-card__subtitle">Nhập mật khẩu mới cho tài khoản của bạn.</p>
      </div>

      @include('components.flash')

      @error('token')
        <div class="alert danger" role="alert">
          <span class="alert__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
          </span>
          <div>
            <p class="alert__title">{{ $message }}</p>
            <p class="alert__desc">Liên kết chỉ dùng được một lần và hết hạn sau {{ (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire') }} phút. <a href="{{ route('password.request') }}" class="link-underline">Xin liên kết mới</a>.</p>
          </div>
        </div>
      @enderror

      <form method="POST" action="{{ route('password.update') }}" class="auth-form">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <div class="form-group">
          <label class="form-label" for="rp-email">Email</label>
          <input id="rp-email" name="email" type="email" value="{{ old('email', $email) }}" class="form-input{{ $errors->has('email') ? ' form-input--error' : '' }}" required autocomplete="email">
          @error('email')
            <span class="form-error">
              <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
              {{ $message }}
            </span>
          @enderror
        </div>

        <div class="form-group">
          <label class="form-label" for="rp-pass">Mật khẩu mới</label>
          <input id="rp-pass" name="password" type="password" class="form-input{{ $errors->has('password') ? ' form-input--error' : '' }}" placeholder="Tối thiểu 8 ký tự" required minlength="8" autocomplete="new-password" aria-describedby="rp-rules">
          <ul class="auth-rules" id="rp-rules">
            <li>Tối thiểu 8 ký tự.</li>
            <li>Nhập lại mật khẩu ở ô bên dưới cho khớp.</li>
          </ul>
          @error('password')
            <span class="form-error">
              <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
              {{ $message }}
            </span>
          @enderror
        </div>

        <div class="form-group">
          <label class="form-label" for="rp-pass2">Nhập lại mật khẩu mới</label>
          <input id="rp-pass2" name="password_confirmation" type="password" class="form-input" placeholder="Xác nhận lại mật khẩu" required minlength="8" autocomplete="new-password">
          <span class="form-error" id="rp-match-error" role="alert" hidden>Mật khẩu nhập lại chưa khớp.</span>
        </div>

        <div class="form-actions form-actions--solo" style="margin-top: var(--space-md);">
          <button type="submit" class="btn btn--primary btn--block">Cập nhật mật khẩu</button>
        </div>
      </form>
    </div>
  </article>
</div>
@endsection

@push('scripts')
<script>
  (function () {
    var form = document.querySelector('form[action="{{ route('password.update') }}"]');
    if (!form) return;
    form.addEventListener('submit', function (e) {
      var err = document.getElementById('rp-match-error');
      var ok = form.elements['password'].value === form.elements['password_confirmation'].value;
      err.hidden = ok;
      if (!ok) e.preventDefault();
    });
  })();
</script>
@endpush
