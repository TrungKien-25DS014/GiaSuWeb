{{-- Thông báo flash (success/error) phong cách Stripe --}}
@if(session('success'))
  <div class="alert success" role="status">
    <span class="alert__icon" aria-hidden="true">
      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
    </span>
    <div><p class="alert__title">{{ session('success') }}</p></div>
  </div>
@endif
@if(session('error'))
  <div class="alert danger" role="alert">
    <span class="alert__icon" aria-hidden="true">
      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
    </span>
    <div><p class="alert__title">{{ session('error') }}</p></div>
  </div>
@endif
