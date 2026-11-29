@extends('layouts.app')
@section('title', 'Quên mật khẩu | GiaSuWeb')
@section('main-class', 'main-content main-content--auth')
@php
  $broker = config('auth.defaults.passwords');
  $expire = (int) config("auth.passwords.$broker.expire");
  $throttle = (int) config("auth.passwords.$broker.throttle");
  $sentTo = session('reset_sent');
@endphp
@section('content')
<div class="container">
  <article class="card auth-card">
    <div class="card__body">
      <div style="text-align: center; margin-bottom: var(--space-xl);">
        <span class="brand-logo__mark" style="margin: 0 auto var(--space-md); width: 44px; height: 44px; font-size: 18px;" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
            <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
          </svg>
        </span>
        <h1 class="auth-card__title">Quên mật khẩu</h1>
        <p class="auth-card__subtitle">Làm theo 3 bước dưới đây để lấy lại quyền truy cập tài khoản.</p>
      </div>

      @include('components.flash')

      <ol class="auth-steps" aria-label="Các bước đặt lại mật khẩu">
        <li>Nhập email bạn đã dùng để đăng ký và bấm "Gửi hướng dẫn".</li>
        <li>Mở thư chúng tôi gửi và bấm nút "Đặt lại mật khẩu".</li>
        <li>Nhập mật khẩu mới rồi đăng nhập lại.</li>
      </ol>

      @if($sentTo)
        <div class="alert success" role="status">
          <span class="alert__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
          </span>
          <div>
            <p class="alert__title">Nếu <strong>{{ $sentTo }}</strong> đã đăng ký tài khoản, chúng tôi đã gửi hướng dẫn đặt lại mật khẩu tới hộp thư này.</p>
            <p class="alert__desc">Hãy kiểm tra cả thư mục Spam/Quảng cáo. Liên kết có hiệu lực trong {{ $expire }} phút.</p>
          </div>
        </div>

        <div class="auth-actions">
          <form method="POST" action="{{ route('password.email') }}">
            @csrf
            <input type="hidden" name="email" value="{{ $sentTo }}">
            <button type="submit" class="btn btn--secondary btn--block" data-resend-btn data-seconds="{{ $throttle }}" data-label="Gửi lại">Gửi lại</button>
          </form>
          <a href="{{ route('login') }}" class="btn btn--primary btn--block">Quay lại đăng nhập</a>
        </div>
      @else
        <p class="auth-note">Liên kết đặt lại mật khẩu có hiệu lực trong {{ $expire }} phút. Nếu không thấy thư, hãy kiểm tra thư mục Spam.</p>

        <form method="POST" action="{{ route('password.email') }}" class="auth-form" novalidate>
          @csrf
          <div class="form-group">
            <label class="form-label" for="fp-email">Email đăng ký</label>
            <input id="fp-email" name="email" type="email" value="{{ old('email') }}" class="form-input{{ $errors->has('email') ? ' form-input--error' : '' }}" placeholder="ban@email.com" required autocomplete="email" autofocus>
            @error('email')
              <span class="form-error" role="alert">
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                {{ $message }}
              </span>
            @enderror
          </div>

          <div class="form-actions form-actions--solo" style="margin-top: var(--space-4);">
            <button type="submit" class="btn btn--primary btn--block">Gửi hướng dẫn đặt lại</button>
          </div>
        </form>

        <p class="auth-switch">
          <a href="{{ route('login') }}" class="link-underline">Quay lại đăng nhập</a>
        </p>
      @endif
    </div>
  </article>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/forgot-password.js') }}"></script>
@endpush
