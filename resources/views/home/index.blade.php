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
      <p class="hero-video__desc">Khám phá hồ sơ gia sư đã kiểm duyệt, lọc theo môn học và đánh giá thực tế. Học thử miễn phí 1–2 buổi trước khi chọn lộ trình.</p>
      <div class="hero-video__actions">
        <a href="{{ route('tutors.index') }}" class="btn btn--primary btn--lg" style="box-shadow: 0 4px 20px rgba(83,58,253,0.4);">
          Tìm gia sư ngay
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
        </a>
        <a href="{{ route('register') }}" class="btn btn--secondary btn--lg" style="background: rgba(255,255,255,0.12); color: #fff; border-color: rgba(255,255,255,0.3); backdrop-filter: blur(8px);">Đăng ký làm gia sư</a>
      </div>
    </div>

    <dl class="hero-stats hero-stats--glass" aria-label="Thống kê GiaSuWeb" data-reveal="fade-up">
      <div class="hero-stats__item">
        <dt class="hero-stats__label">Gia sư hoạt động</dt>
        <dd class="hero-stats__value tabular" id="stat-active-teachers">{{ number_format($stats['active_teachers'] ?? 0, 0, ',', '.') }}</dd>
      </div>
      <div class="hero-stats__item">
        <dt class="hero-stats__label">Khóa học đang mở</dt>
        <dd class="hero-stats__value tabular" id="stat-open-courses">{{ number_format($stats['open_courses'] ?? 0, 0, ',', '.') }}</dd>
      </div>
      <div class="hero-stats__item">
        <dt class="hero-stats__label">Lượt hoàn tất khóa học</dt>
        <dd class="hero-stats__value tabular" id="stat-completed-enrollments">{{ number_format($stats['completed_enrollments'] ?? 0, 0, ',', '.') }}</dd>
      </div>
      <div class="hero-stats__item">
        <dt class="hero-stats__label">Đánh giá trung bình</dt>
        <dd class="hero-stats__value tabular" id="stat-avg-rating">{{ !empty($stats['avg_rating']) ? number_format($stats['avg_rating'], 1).'/5' : '—' }}</dd>
      </div>
    </dl>
  </section>

  {{-- GIA SƯ: gia sư nổi bật trước, sau đó bổ sung hồ sơ ngẫu nhiên không trùng --}}
  <section class="home-band" id="teacher-map" aria-labelledby="tutors-grid-heading">
    <div class="container">
      <header class="home-head" data-reveal="fade-up">
        <div>
          <p class="home-eyebrow">Hồ sơ công khai đã được duyệt</p>
          <h2 class="home-title" id="tutors-grid-heading">Gặp gỡ các <span>gia sư nổi bật</span></h2>
          <p class="home-section-desc">Xem môn dạy, kinh nghiệm, khóa học và đánh giá thực tế của từng gia sư.</p>
        </div>
      </header>

      @if($tutors->isEmpty())
        <p class="home-empty">Chưa có gia sư nào được hiển thị công khai.</p>
      @else
        <div class="ts-page ts-library">
          <ul class="tc-grid ts-grid" id="home-tutor-grid" role="list">
            @foreach($tutors as $i => $tutor)
              @include('partials.tutor-scholar-card', ['tutor' => $tutor, 'delay' => ($i % 5) * 70])
            @endforeach
          </ul>
        </div>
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

    <section class="home-band" id="featured-courses" aria-labelledby="home-courses-heading">
      <div class="container">
        <header class="home-head" data-reveal="fade-up">
          <div>
            <p class="home-eyebrow">Khóa học đang mở</p>
            <h2 class="home-title" id="home-courses-heading">Chọn khóa học <span>phù hợp với bạn</span></h2>
            <p class="home-section-desc">Khám phá khóa học đang tuyển sinh cùng gia sư đã được kiểm duyệt.</p>
          </div>
        </header>

        @if($courses->isEmpty())
          <p class="home-empty">Chưa có khóa học nào đang mở.</p>
        @else
          <div class="grid grid--5 home-course-grid" id="home-course-grid">
            @foreach($courses as $course)
              @php
                $courseTeacher = $course->teacher;
                $courseTeacherUser = $courseTeacher?->user;
                $courseRating = (float) ($courseTeacher?->rating_avg_month ?? 0);
                $seatsLeft = $course->max_students === null ? null : max(0, $course->max_students - $course->seats_taken);
                $courseProfileUrl = $tutorMode === 'student'
                  ? route('student.dashboard', ['teacher_id' => $course->teacher_id]).'#teacher-map'
                  : route('home', ['teacher_id' => $course->teacher_id]).'#teacher-map';
              @endphp
              @include('partials.course-reference-card', [
                'course' => $course,
                'teacherUser' => $courseTeacherUser,
                'rating' => $courseRating,
                'seatsLeft' => $seatsLeft,
                'linkHref' => $courseProfileUrl,
                'actionHref' => $courseProfileUrl,
                'actionType' => 'link',
                'actionText' => 'Xem gia sư',
                'cardClass' => 'card course-card home-course-card',
                'revealDelay' => ($loop->index % 5) * 70,
              ])
            @endforeach
          </div>
          <p class="tc-more">
            <a href="{{ route('tutors.index') }}" class="home-link">
              Tìm thêm khóa học và gia sư
              <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
            </a>
          </p>
        @endif
      </div>
    </section>

  <!-- LỘ TRÌNH HỌC TẬP -->
  <section class="home-band home-band--roadmap" id="home-roadmap" aria-labelledby="roadmap-heading">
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
        <p class="roadmap__lead">Tìm gia sư phù hợp, học thử miễn phí và theo dõi lộ trình qua từng buổi học trực tuyến.</p>

        <ol class="roadmap__steps">
          <li>
            <span class="roadmap__num" aria-hidden="true">01</span>
            <div>
              <h3>Tìm gia sư theo môn học</h3>
              <p>Lọc hồ sơ theo môn dạy, đánh giá và kinh nghiệm.</p>
            </div>
          </li>
          <li>
            <span class="roadmap__num" aria-hidden="true">02</span>
            <div>
              <h3>Xem hồ sơ và đăng ký khóa học</h3>
              <p>Đọc thông tin gia sư, chọn khóa học đang mở phù hợp.</p>
            </div>
          </li>
          <li>
            <span class="roadmap__num" aria-hidden="true">03</span>
            <div>
              <h3>Học thử miễn phí 1–2 buổi</h3>
              <p>Làm quen với gia sư và cách học trước khi tiếp tục.</p>
            </div>
          </li>
          <li>
            <span class="roadmap__num" aria-hidden="true">04</span>
            <div>
              <h3>Đánh giá và tiếp tục lộ trình</h3>
              <p>Chia sẻ nhận xét sau khóa học và chọn mục tiêu tiếp theo.</p>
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

  {{-- BẢNG TIN HOẠT ĐỘNG HÔM NAY --}}
  <section class="home-band" id="todays-feed" aria-labelledby="feed-heading">
    <div class="container">
      <header class="home-head" data-reveal="fade-up">
        <div>
          <p class="home-eyebrow">Cộng đồng GiaSuWeb</p>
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
            <li class="feed-row"{{ $loop->index >= 10 ? ' hidden data-feed-extra' : '' }}>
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
          @if($activities->count() > 10)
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

  @include('partials.tutor-profile-panel', ['canEnroll' => auth()->user()?->role === 'student', 'isGuest' => ! auth()->check()])
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/tutors-scholar.css') }}?v={{ filemtime(public_path('css/tutors-scholar.css')) }}">
<link rel="stylesheet" href="{{ asset('css/home-landing.css') }}?v={{ filemtime(public_path('css/home-landing.css')) }}">
<style>
  html { scroll-behavior: smooth; }
</style>
@endpush

@push('scripts')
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
