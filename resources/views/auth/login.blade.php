@extends('layouts.app')
@section('title', 'Đăng nhập | GiaSuWeb')
@section('main-class', 'main-content main-content--auth')
@section('content')
<div class="container">
  <article class="card auth-card">
    <div class="card__body" id="auth-alert-zone">
      <div style="text-align: center; margin-bottom: var(--space-xl);">
        <span class="brand-logo__mark" style="margin: 0 auto var(--space-md); width: 44px; height: 44px; font-size: 18px;" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1-2.5-2.5Z"/>
            <path d="M6 6h10"/>
            <path d="M6 10h7"/>
          </svg>
        </span>
        <h1 class="auth-card__title">Đăng nhập</h1>
        <p class="auth-card__subtitle">Chào mừng bạn quay lại nền tảng GiaSuWeb.</p>
      </div>

      @include('components.flash')

      <form method="POST" action="{{ route('login.attempt') }}" class="auth-form">
        @csrf
        <div class="form-group">
          <label class="form-label" for="login-email">Email</label>
          <input id="login-email" name="email" type="email" value="{{ old('email') }}" class="form-input{{ $errors->has('email') ? ' form-input--error' : '' }}" placeholder="ban@email.com" required autocomplete="email" autofocus>
          @error('email')
            <span class="form-error">
              <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
              {{ $message }}
            </span>
          @enderror
        </div>

        <div class="form-group">
          <div style="display: flex; justify-content: space-between; align-items: baseline;">
            <label class="form-label" for="login-pass">Mật khẩu</label>
            <span class="form-hint"><a href="{{ route('password.request') }}">Quên mật khẩu?</a></span>
          </div>
          <input id="login-pass" name="password" type="password" class="form-input{{ $errors->has('password') ? ' form-input--error' : '' }}" placeholder="••••••••" required autocomplete="current-password">
          @error('password')
            <span class="form-error">
              <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
              {{ $message }}
            </span>
          @enderror
        </div>

        <div class="form-actions form-actions--solo" style="margin-top: var(--space-md);">
          <button type="submit" class="btn btn--primary btn--block" id="btn-login">Đăng nhập</button>
        </div>
      </form>

      <p class="auth-switch">Chưa có tài khoản? <a href="{{ route('register') }}" class="link-underline">Tạo tài khoản mới</a></p>
    </div>
  </article>
</div>
@endsection
