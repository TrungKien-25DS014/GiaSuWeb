@extends('layouts.app')
@section('title', 'GiaSuWeb | Nền tảng học trực tuyến & kết nối gia sư hàng đầu')
@section('body-class', auth()->user()?->role === 'admin' ? '' : 'body--home')
@section('main-class', 'main-content main-content--home')
@section('content')
  <!-- HERO STRIPE STYLE -->
  <section class="hero-video" aria-label="Giới thiệu">
    @php
      $heroMp4 = file_exists(public_path('videos/hero.mp4'));
      $heroPoster = file_exists(public_path('images/hero-poster.png'));
    @endphp
    @if($heroMp4)
      <video class="hero-video__media" autoplay muted loop playsinline preload="metadata"
             @if($heroPoster) poster="{{ asset('images/hero-poster.png') }}" @endif aria-hidden="true">
        <source src="{{ asset('videos/hero.mp4') }}" type="video/mp4">
      </video>
    @elseif($heroPoster)
      <img class="hero-video__media" src="{{ asset('images/hero-poster.png') }}" alt="" aria-hidden="true">
    @endif

    <div class="hero-video__content" data-reveal="fade-up">
      <span class="hero-video__eyebrow">Học tập · Kết nối · Phát triển tương lai</span>
      <h1 class="hero-video__title">
        <span>Tìm đúng gia sư.</span>
        <span style="color: var(--color-primary-subtle, #b9b9f9);">Mở ra chân trời mới.</span>
      </h1>
      <p class="hero-video__desc">Nền tảng kết nối học viên với đội ngũ gia sư hàng đầu thông qua lớp học tương tác trực tuyến thời gian thực.</p>
      <div class="hero-video__actions">
        <a href="#teacher-map" class="btn btn--primary btn--lg" style="box-shadow: 0 4px 20px rgba(83,58,253,0.4);">
          Tìm gia sư ngay
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
        </a>
        <a href="#featured-tutors" class="btn btn--secondary btn--lg" style="background: rgba(255,255,255,0.12); color: #fff; border-color: rgba(255,255,255,0.3); backdrop-filter: blur(8px);">Khám phá khóa học</a>
      </div>
    </div>

    <dl class="hero-stats" data-reveal="fade-up">
      <div class="hero-stats__item">
        <dt class="hero-stats__label">Gia sư đang hoạt động</dt>
        <dd class="hero-stats__value tabular" id="stat-online-teachers">{{ number_format($stats['online_teachers'] ?? 0, 0, ',', '.') }}</dd>
      </div>
      <div class="hero-stats__item">
        <dt class="hero-stats__label">Khóa học đang mở</dt>
        <dd class="hero-stats__value tabular" id="stat-open-courses">{{ number_format($stats['open_courses'] ?? 0, 0, ',', '.') }}</dd>
      </div>
      <div class="hero-stats__item">
        <dt class="hero-stats__label">Buổi học hoàn thành</dt>
        <dd class="hero-stats__value tabular">10.000+</dd>
      </div>
      <div class="hero-stats__item">
        <dt class="hero-stats__label">Đánh giá trung bình</dt>
        <dd class="hero-stats__value tabular" id="stat-avg-rating">{{ !empty($stats['avg_rating']) ? number_format($stats['avg_rating'], 1).'/5' : '—' }}</dd>
      </div>
    </dl>
  </section>

  {{-- BANNER TRANG CHỦ (Admin quản lý tại /admin/banners, slot "home"; ẩn với khách chưa đăng nhập) --}}
  @auth
    @if(isset($homeBanners) && $homeBanners->isNotEmpty())
      <section class="hb" id="home-banners" aria-roledescription="carousel" aria-label="Banner nổi bật">
        <div class="container">
          <div class="hb__viewport">
            @foreach($homeBanners as $b)
              @php $img = '<img class="hb__img" src="'.e($b->url()).'" alt="'.e($b->title ?: 'Banner').'" '.($loop->first ? 'fetchpriority="high"' : 'loading="lazy"').' decoding="async">'; @endphp
              <div class="hb__slide {{ $loop->first ? 'is-active' : '' }}" data-hb-slide @unless($loop->first) aria-hidden="true" @endunless>
                @if($b->link_url)
                  <a href="{{ $b->link_url }}" target="_blank" rel="noopener noreferrer">{!! $img !!}</a>
                @else
                  {!! $img !!}
                @endif
              </div>
            @endforeach
            @if($homeBanners->count() > 1)
              <div class="hb__dots" role="tablist" aria-label="Chọn banner">
                @foreach($homeBanners as $b)
                  <button type="button" class="hb__dot {{ $loop->first ? 'is-active' : '' }}" data-hb-dot="{{ $loop->index }}" aria-label="Banner {{ $loop->iteration }}"></button>
                @endforeach
              </div>
            @endif
          </div>
        </div>
      </section>
    @endif
  @endauth

  {{-- GIA SƯ: lưới gia sư ngẫu nhiên --}}
  <section class="home-band" id="teacher-map" aria-labelledby="tutors-grid-heading">
    <div class="container">
      <header class="home-head" data-reveal="fade-up">
        <div>
          <p class="home-eyebrow">Đội ngũ chuyên nghiệp</p>
          <h2 class="home-title" id="tutors-grid-heading">Gặp gỡ các <span>gia sư hàng đầu</span></h2>
        </div>
      </header>

      @if($tutors->isEmpty())
        <p class="home-empty">Chưa có gia sư nào được hiển thị công khai.</p>
      @else
        <ul class="tc-grid" id="home-tutor-grid" role="list">
          @foreach($tutors as $i => $tutor)
            @include('partials.tutor-grid-card', ['tutor' => $tutor, 'delay' => ($i % 5) * 70])
          @endforeach
        </ul>
        <p class="tc-more">
          <a href="{{ route('tutors.index') }}" class="home-link">
            Xem tất cả gia sư trên hệ thống
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
          </a>
        </p>
      @endif
    </div>
  </section>

  @php
    $homeRole = auth()->user()?->role;
    $tutorMode = auth()->check() ? ($homeRole === 'student' ? 'student' : 'anchor') : 'guest';
    $startUrl = match ($homeRole) {
      'student' => route('student.dashboard').'#teacher-map',
      'teacher' => route('teacher.dashboard'),
      'admin' => route('admin.dashboard'),
      default => route('register'),
    };
    $roadmapImg = $roadmapBannerUrl ?? (file_exists(public_path('images/roadmap.jpg')) ? asset('images/roadmap.jpg') : null);
    $feedProfileUrl = fn ($teacherId) => $tutorMode === 'student'
      ? route('student.dashboard', ['teacher_id' => $teacherId]).'#teacher-map'
      : route('home', ['teacher_id' => $teacherId]).'#teacher-map';
  @endphp

  {{-- BẢNG TIN HOẠT ĐỘNG HÔM NAY --}}
  <section class="home-band" id="todays-feed" aria-labelledby="feed-heading" style="background: var(--color-canvas-soft);">
    <div class="container">
      <header class="home-head" data-reveal="fade-up">
        <div>
          <h2 class="home-title" id="feed-heading">Bảng tin hôm nay</h2>
        </div>
      </header>

      @if($activities->isEmpty())
        <div class="feed-list" data-reveal="fade-up">
          <div class="feed-empty">
            <svg viewBox="0 0 24 24" width="36" height="36" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="margin: 0 auto; color: var(--color-ink-mute);"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            <strong>Chưa có hoạt động mới</strong>
            <span>Khi có gia sư mới hoặc khóa học mới, thông tin sẽ hiển thị tự động tại đây.</span>
          </div>
        </div>
      @else
        <ol class="feed-list" id="home-feed" data-reveal="fade-up" data-reveal-delay="80">
          @foreach($activities as $act)
            <li class="feed-row"{{ $loop->index >= 5 ? ' hidden data-feed-extra' : '' }}>
              <span class="feed-row__icon feed-row__icon--{{ $act['type'] }}" aria-hidden="true">
                @if($act['type'] === 'teacher')
                  <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M16 11h6"/></svg>
                @else
                  <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1-2.5-2.5Z"/><polyline points="10 2 10 10 13 7 16 10 16 2"/></svg>
                @endif
              </span>
              <div class="feed-row__main">
                <span class="feed-row__kind">{{ $act['type'] === 'teacher' ? 'Gia sư mới tham gia' : 'Khóa học mới xuất bản' }}</span>
                <span class="feed-row__title">{{ $act['title'] }}</span>
                @if($act['detail'])<span class="feed-row__detail">{{ $act['detail'] }}</span>@endif
              </div>
              <div class="feed-row__side">
                <time datetime="{{ $act['at']->toIso8601String() }}" title="{{ $act['at']->format('d/m/Y H:i') }}" class="tabular">{{ $act['at']->diffForHumans() }}</time>
                @if($tutorMode !== 'guest' && $act['teacher_id'])
                  <a class="feed-row__link" href="{{ $feedProfileUrl($act['teacher_id']) }}" aria-label="Xem hồ sơ gia sư: {{ $act['title'] }}">Xem hồ sơ</a>
                @endif
              </div>
            </li>
          @endforeach
          @if($activities->count() > 5)
            <li class="feed-row feed-row--more">
              <button type="button" class="feed-more-btn" id="home-feed-toggle" aria-expanded="false" data-total="{{ $activities->count() }}">
                <span data-feed-label>Hiển thị tất cả ({{ $activities->count() }})</span>
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
              </button>
            </li>
          @endif
        </ol>
      @endif
    </div>
  </section>

  <!-- GIA SƯ NỔI BẬT TUẦN NÀY -->
  <section class="home-band" id="featured-tutors" aria-labelledby="tutors-heading">
    <div class="container">
      <header class="home-head" data-reveal="fade-up">
        <div>
          <p class="home-eyebrow">Được yêu thích tuần này</p>
          <h2 class="home-title" id="tutors-heading">Gia sư nổi bật <span>gần bạn</span></h2>
        </div>
      </header>

      <div class="tutor-grid" id="featured-tutors-grid">
        @forelse($featuredCourses as $course)
          @php
            $teacher = $course->teacher;
            $tUser = $teacher?->user;
            $isLive = in_array($teacher?->id, $liveTeacherIds ?? [], true);
            $isOnline = $isLive || in_array($teacher?->id, $onlineTeacherIds ?? [], true);
            $rating = (float) ($teacher?->rating_avg_month ?? 0);
            $tone = ['orange', 'blue', 'green'][$loop->index % 3];
            $profileUrl = $tutorMode === 'student'
              ? route('student.dashboard', ['teacher_id' => $teacher?->id]).'#teacher-map'
              : route('home', ['teacher_id' => $teacher?->id]).'#teacher-map';
          @endphp
          <article class="tutor-tile" data-reveal="fade-up" data-reveal-delay="{{ $loop->index * 110 }}">
            <div class="tutor-tile__avatar">
              <img src="{{ $tUser?->avatar_url ?: 'https://i.pravatar.cc/96?u='.$teacher?->id }}" alt="Ảnh đại diện gia sư {{ $tUser?->full_name }}" width="72" height="72" loading="lazy">
              <span class="tutor-tile__dot{{ $isOnline ? ' tutor-tile__dot--on' : '' }}" aria-hidden="true"></span>
            </div>
            <span class="tutor-tile__tag tutor-tile__tag--{{ $tone }}">{{ $course->subject }}</span>
            <h3 class="tutor-tile__name">{{ $tUser?->full_name ?: 'Gia sư' }}</h3>
            <p class="tutor-tile__meta" aria-label="{{ $rating }} trên 5 sao">
              <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="m12 2.5 2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.4 6.1 20.5l1.2-6.5L2.5 9.4l6.6-.9L12 2.5Z"/></svg>
              <strong class="tabular">{{ $rating > 0 ? number_format($rating, 1) : 'Mới' }}</strong>
              <span class="tabular">• {{ $course->num_live_sessions }} buổi livestream</span>
            </p>
            <p class="tutor-tile__status">
              <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
              {{ $isLive ? 'Đang livestream' : ($isOnline ? 'Đang online' : 'Ngoại tuyến') }}
            </p>
            @if($tutorMode === 'guest')
              <a href="{{ route('login') }}" class="tutor-tile__cta" data-auth-modal="login">
                Đăng nhập để xem
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
              </a>
            @else
              <a href="{{ $profileUrl }}" class="tutor-tile__cta">
                Xem hồ sơ
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
              </a>
            @endif
          </article>
        @empty
          <p class="home-empty">Chưa có khóa học nổi bật nào trong tuần này.</p>
        @endforelse
      </div>
    </div>
  </section>

  <!-- LỘ TRÌNH HỌC TẬP -->
  <section class="home-band" aria-labelledby="roadmap-heading">
    <div class="container roadmap">
      <figure class="roadmap__media" data-reveal="fade-right">
        @if($roadmapImg)
          <img src="{{ $roadmapImg }}" alt="Gia sư đang hướng dẫn học sinh" loading="lazy">
        @else
          <div class="roadmap__placeholder" aria-hidden="true"></div>
        @endif
        <figcaption class="roadmap__badge">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 2 4 14h7l-1 8 9-12h-7l1-8Z"/></svg>
          Học trực quan · Tiến bộ mỗi ngày
        </figcaption>
      </figure>

      <div class="roadmap__body" data-reveal="fade-left">
        <p class="home-eyebrow">Khởi đầu đơn giản</p>
        <h2 class="home-title" id="roadmap-heading">Lộ trình được thiết kế riêng<br><span>cho mục tiêu của bạn</span></h2>
        <p class="roadmap__lead">Học tập bài bản, trực quan với sự đồng hành của gia sư giàu kinh nghiệm. Theo dõi tiến trình qua từng buổi học livestream.</p>

        <ol class="roadmap__steps">
          <li>
            <span class="roadmap__num" aria-hidden="true">01</span>
            <div>
              <h3>Chọn vai trò học viên hoặc gia sư</h3>
              <p>Đăng ký tài khoản nhanh chóng chỉ trong vài thao tác đơn giản.</p>
            </div>
          </li>
          <li>
            <span class="roadmap__num" aria-hidden="true">02</span>
            <div>
              <h3>Tìm kiếm gia sư phù hợp</h3>
              <p>Lọc theo môn học, vị trí bản đồ, mức học phí và đánh giá sao thực tế.</p>
            </div>
          </li>
          <li>
            <span class="roadmap__num" aria-hidden="true">03</span>
            <div>
              <h3>Tham gia học trực tuyến tương tác</h3>
              <p>Học trực tiếp qua phòng học số, hỏi đáp hai chiều và tài liệu đính kèm.</p>
            </div>
          </li>
        </ol>

        <a href="{{ $startUrl }}" class="btn btn--primary btn--lg" style="box-shadow: 0 4px 16px rgba(83,58,253,0.35);">
          Bắt đầu ngay hôm nay
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
        </a>
      </div>
    </div>
  </section>

  @include('partials.tutor-profile-panel', ['canEnroll' => auth()->user()?->role === 'student', 'isGuest' => ! auth()->check()])
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/banner.css') }}">
<style>
  html { scroll-behavior: smooth; }
</style>
@endpush

@push('scripts')
@auth
<script src="{{ asset('js/home-banner.js') }}"></script>
@endauth
<script>
  document.getElementById('home-feed-toggle')?.addEventListener('click', function () {
    const list = document.getElementById('home-feed');
    if (!list) return;
    const expanded = this.getAttribute('aria-expanded') === 'true';
    list.querySelectorAll('[data-feed-extra]').forEach(function (el) { el.hidden = expanded; });
    this.setAttribute('aria-expanded', expanded ? 'false' : 'true');
    const label = this.querySelector('[data-feed-label]');
    if (label) label.textContent = expanded ? 'Hiển thị tất cả (' + this.dataset.total + ')' : 'Thu gọn';
  });
</script>
@endpush
