@php
  $navUser = auth()->user();
  $navRole = $navUser?->role;
  $active = fn (string ...$names) => request()->routeIs(...$names) ? ' main-nav__link--active' : '';
  $avatar = $navUser?->avatar_url ?: 'https://i.pravatar.cc/64?u='.($navUser?->id ?? 'guest');
@endphp
<header class="site-header">
  <div class="container site-header__bar">
    @include('components.header', ['tag' => $navRole === 'teacher' ? 'Gia sư' : ($navRole === 'admin' ? 'Quản trị' : null)])

    @if($navRole !== 'admin')
    <nav class="main-nav" id="main-nav-menu" aria-label="Điều hướng chính">
      <ul class="main-nav__list">
        @if($navRole === 'teacher')
          <li><a href="{{ route('teacher.dashboard') }}" class="main-nav__link{{ $active('teacher.dashboard') }}">Trang chủ</a></li>
          <li>
            <a href="{{ route('teacher.courses.index') }}" class="main-nav__link{{ $active('teacher.courses.*') }}">
              Khóa dạy của bạn
              @if($navPendingEnrollmentCount > 0)
                <span class="main-nav__badge" data-nav-pending-count aria-label="{{ $navPendingEnrollmentCount }} đơn chờ xác nhận">{{ $navPendingEnrollmentCount }}</span>
              @endif
            </a>
          </li>
          <li><a href="{{ route('tutors.index') }}" class="main-nav__link{{ $active('tutors.index') }}">Danh sách gia sư</a></li>
        @else
          <li><a href="{{ $navRole === 'student' ? route('student.dashboard') : route('home') }}" class="main-nav__link{{ $active('home', 'student.dashboard') }}" data-nav-home>Trang chủ</a></li>
          <li><a href="{{ route('tutors.index') }}" class="main-nav__link{{ $active('tutors.index') }}" data-nav-map>Gia sư</a></li>
          @if($navRole === 'student')
            <li><a href="{{ route('student.courses') }}" class="main-nav__link{{ $active('student.courses', 'student.courses.show') }}">Học tập</a></li>
          @endif
        @endif
        <li><a href="{{ route('community') }}" class="main-nav__link{{ $active('community') }}">Cộng đồng</a></li>
        <li><a href="{{ route('achievements') }}" class="main-nav__link{{ $active('achievements') }}">Thành tích</a></li>
      </ul>
    </nav>
    @endif

    <div class="header-actions">
      @auth
        {{-- Chuông thông báo — dùng chung cho cả 3 role (mục 1.3), đặt ngoài mọi @if($navRole===...) --}}
        <div class="notif-bell" data-notif-root>
          <button type="button" class="notif-bell__btn" data-notif-toggle aria-expanded="false" aria-controls="navbar-notifications" aria-label="Thông báo">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
              <path d="M6 8a6 6 0 1 1 12 0c0 4 1.5 5.5 2 6.5H4c.5-1 2-2.5 2-6.5Z" stroke-linecap="round" stroke-linejoin="round"/>
              <path d="M9.5 18a2.5 2.5 0 0 0 5 0" stroke-linecap="round"/>
            </svg>
            <span class="notif-bell__badge" data-notif-badge aria-hidden="true" hidden>0</span>
          </button>

          <section id="navbar-notifications" class="notif-dropdown" data-notif-dropdown aria-labelledby="navbar-notification-title" hidden>
            <div class="notif-dropdown__header">
              <h2 id="navbar-notification-title">Thông báo</h2>
              <button type="button" class="notif-dropdown__mark-all" data-notif-mark-all disabled>Đánh dấu tất cả đã đọc</button>
            </div>
            <div class="notif-dropdown__tabs" role="group" aria-label="Lọc thông báo">
              <button type="button" class="notif-dropdown__tab" data-notif-tab="all" aria-pressed="true">Tất cả</button>
              <button type="button" class="notif-dropdown__tab" data-notif-tab="unread" aria-pressed="false">Chưa đọc <span data-notif-unread-count>0</span></button>
            </div>
            <div class="notif-dropdown__content" data-notif-content>
              <p class="notif-dropdown__status" data-notif-status role="status"></p>
              <ul class="notif-dropdown__list" data-notif-list aria-label="Danh sách thông báo"></ul>
              <div class="notif-dropdown__empty" data-notif-empty hidden>
                <span class="notif-dropdown__empty-icon" aria-hidden="true">
                  <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                </span>
                <strong data-notif-empty-title></strong>
                <p data-notif-empty-description></p>
              </div>
            </div>
            <div class="notif-dropdown__footer" data-notif-footer hidden>
              <button type="button" class="notif-dropdown__more" data-notif-more>Xem thêm thông báo</button>
            </div>
          </section>
        </div>

        {{-- Dropdown avatar — "Xem thông tin cá nhân" và "Đăng xuất" dùng chung 3 role --}}
        <div class="avatar-dropdown" data-avatar-root>
          <button type="button" class="avatar-dropdown__trigger" data-avatar-toggle aria-haspopup="true" aria-expanded="false">
            <img class="avatar avatar--sm" src="{{ $avatar }}" alt="Ảnh đại diện của {{ $navUser->full_name }}">
          </button>

          <div class="avatar-dropdown__menu" data-avatar-menu hidden>
            <button type="button" class="avatar-dropdown__item" data-open-profile-modal>Xem thông tin cá nhân</button>
            <button type="button" class="avatar-dropdown__item avatar-dropdown__item--danger" data-open-logout-confirm>Đăng xuất</button>
          </div>

          {{-- Popup xác nhận đăng xuất --}}
          <div class="confirm-popover" data-logout-confirm hidden>
            <p>Bạn có chắc muốn đăng xuất?</p>
            <div class="confirm-popover__actions">
              <button type="button" class="btn btn--secondary btn--sm" data-logout-cancel>Hủy</button>
              <form method="POST" action="{{ route('logout') }}" style="display:inline">
                @csrf
                <button type="submit" class="btn btn--primary btn--sm">Đồng ý</button>
              </form>
            </div>
          </div>
        </div>
      @else
        @unless(request()->routeIs('login', 'register'))
          <a href="{{ route('login') }}" class="btn btn--outline btn--sm" data-auth-modal="login">Đăng nhập</a>
          <a href="{{ route('register') }}" class="btn btn--primary btn--sm" data-auth-modal="register">Đăng ký</a>
        @endunless
      @endauth

      @auth
        @if($navRole !== 'admin')
          <button type="button" class="mobile-nav-toggle" aria-label="Menu" onclick="document.getElementById('main-nav-menu')?.classList.toggle('is-open')">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <line x1="3" y1="12" x2="21" y2="12"></line>
              <line x1="3" y1="6" x2="21" y2="6"></line>
              <line x1="3" y1="18" x2="21" y2="18"></line>
            </svg>
          </button>
        @endif
      @endauth
    </div>
  </div>
</header>
