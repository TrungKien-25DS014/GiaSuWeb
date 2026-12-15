@extends('layouts.app')
@section('title', 'Học tập | GiaSuKetNoi')
@section('content')
@php
  $statusBadge = [
    'pending_confirmation' => ['sh-pill--warning', 'Chờ gia sư xác nhận'],
    'active' => ['sh-pill--success', 'Đang học'], 'completed' => ['sh-pill--success', 'Hoàn tất'],
    'rejected' => ['sh-pill--danger', 'Bị từ chối'], 'abandoned' => ['sh-pill--warning', 'Nghỉ ngang'], 'cancelled' => ['sh-pill--danger', 'Đã hủy'],
  ];
  $subjectTheme = ['Toán' => 'green', 'Tiếng Anh' => 'coral', 'Lập trình' => 'blue', 'Vật lý' => 'green'];
  $themeCycle = ['green', 'blue', 'coral'];
  $enrolledTabs = ['' => 'Tất cả', 'yes' => 'Đã đăng ký', 'no' => 'Chưa đăng ký'];
  $isSchedule = ($activeTab ?? 'courses') === 'schedule';
@endphp
<div class="container sh sched" id="student-learn">
  @include('components.flash')

  @if(request()->query('registered'))
    <div class="alert" role="status" style="margin-bottom:var(--space-4,1rem)">
      <span class="alert__icon alert__icon--success" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
      </span>
      <div><p class="alert__title">Đã gửi đăng ký khóa học, vui lòng chờ gia sư xác nhận.</p></div>
    </div>
  @endif

  {{-- ---- Tiêu đề trang ---- --}}
  <div class="sl-head" data-reveal="fade-up">
    <h1 class="sl-head__title">Học tập</h1>
    <p class="sl-head__desc">Quản lý khóa học và theo dõi lịch livestream của bạn</p>
  </div>

  {{-- ---- Tab chính: Khóa học / Lịch học ---- --}}
  <div class="sl-tabs-wrap" data-reveal="fade-up" data-reveal-delay="80">
    <div class="sl-tabs" role="tablist" aria-label="Chuyển giữa khóa học và lịch">
      <button type="button" role="tab" class="sl-tab{{ !$isSchedule ? ' is-active' : '' }}" data-sl-tab="courses" aria-selected="{{ !$isSchedule ? 'true' : 'false' }}" aria-controls="panel-courses" id="tab-courses">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v15H6.5A2.5 2.5 0 0 0 4 20.5v-15Z"/><path d="M4 20.5A2.5 2.5 0 0 0 6.5 23H20"/></svg>
        Khóa học
      </button>
      <button type="button" role="tab" class="sl-tab{{ $isSchedule ? ' is-active' : '' }}" data-sl-tab="schedule" aria-selected="{{ $isSchedule ? 'true' : 'false' }}" aria-controls="panel-schedule" id="tab-schedule">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
        Lịch học
      </button>
      <span class="sl-tab__indicator" aria-hidden="true"></span>
    </div>
  </div>

  {{-- ==================== PANEL: KHÓA HỌC ==================== --}}
  <div id="panel-courses" role="tabpanel" aria-labelledby="tab-courses" class="sl-panel{{ !$isSchedule ? ' is-active' : '' }}">

    {{-- Lọc theo trạng thái đăng ký --}}
    <div class="sh-ctabs sh-ctabs--static" data-reveal="fade-up" data-reveal-delay="100">
      <div class="sh-ctabs__list" role="group" aria-label="Lọc theo trạng thái đăng ký">
        @foreach($enrolledTabs as $key => $label)
          <a href="{{ route('student.courses', array_filter(['subject' => $subject, 'enrolled' => $key])) }}"
             class="sh-ctab{{ $enrolled === $key ? ' is-active' : '' }}" @if($enrolled === $key) aria-current="true" @endif>{{ $label }}</a>
        @endforeach
      </div>
    </div>

    {{-- Lọc theo môn học --}}
    <div class="filter-bar mb-6" role="group" aria-label="Lọc theo môn học" data-reveal="fade-up" data-reveal-delay="140">
      <a href="{{ route('student.courses', array_filter(['enrolled' => $enrolled])) }}"
         class="tag{{ $subject === '' ? ' tag--active' : '' }}">Tất cả môn học</a>
      @foreach($subjects as $s)
        <a href="{{ route('student.courses', array_filter(['subject' => $s, 'enrolled' => $enrolled])) }}"
           class="tag{{ $subject === $s ? ' tag--active' : '' }}">{{ $s }}</a>
      @endforeach
    </div>

    @if($courses->isEmpty())
      <div class="sh-empty" data-reveal="fade-up">
        <div class="sh-empty__icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v15H6.5A2.5 2.5 0 0 0 4 20.5v-15Z"/><path d="M4 20.5A2.5 2.5 0 0 0 6.5 23H20"/></svg>
        </div>
        <p class="sh-empty__text">Không có khóa học nào phù hợp với bộ lọc hiện tại.</p>
      </div>
    @else
      <div class="sh-cgrid" id="courses-grid">
        @foreach($courses as $i => $course)
          @php
            $enrollment = $course->enrollment;
            $tUser = $course->teacher?->user;
            $tone = $subjectTheme[$course->subject] ?? $themeCycle[$i % 3];
            $rating = (int) ($course->teacher?->rating_total ?? 0);
            $seatsLeft = $course->max_students === null ? null : max(0, $course->max_students - $course->seats_taken);
            $href = $enrollment
              ? route('student.courses.show', $enrollment->id)
              : route('student.dashboard', ['teacher_id' => $course->teacher_id]).'#teacher-map';
          @endphp
          @if(! $enrollment)
            @include('partials.course-reference-card', [
              'course' => $course,
              'teacherUser' => $tUser,
              'rating' => $rating,
              'seatsLeft' => $seatsLeft,
              'linkHref' => $href,
              'actionType' => 'enroll',
              'actionText' => 'Đăng ký ngay',
              'actionDisabled' => $seatsLeft !== null && $seatsLeft <= 0,
              'cardClass' => 'sh-cc sh-cc--'.$tone,
              'revealDelay' => ($i % 4) * 90,
            ])
          @else
            @php
              [$pillClass, $pillText] = $statusBadge[$enrollment->status] ?? ['sh-pill--neutral', $enrollment->status];
              $progress = $course->progress;
              $percent = $progress['total'] ? (int) round($progress['completed'] / $progress['total'] * 100) : 0;
              $teacherName = $tUser?->full_name ?: 'Gia sư';
              $nameParts = preg_split('/\s+/u', trim($teacherName), -1, PREG_SPLIT_NO_EMPTY);
              $teacherInitials = mb_strtoupper(mb_substr($nameParts[0] ?? 'G', 0, 1).(count($nameParts) > 1 ? mb_substr(end($nameParts), 0, 1) : ''));
              $ns = $course->next_session;
            @endphp
            <article class="sh-cc sh-cc--{{ $tone }}" data-card-design="reference" data-reveal="fade-up" data-reveal-delay="{{ ($i % 4) * 90 }}">
              <div class="course-reference-card__top">
                <span class="course-reference-card__eyebrow">Khóa học</span>
                <span class="student-course-card__status {{ $pillClass }}">{{ $pillText }}</span>
              </div>
              <h3 class="course-reference-card__title">
                <a class="course-reference-card__link" href="{{ $href }}">{{ $course->subject }}</a>
              </h3>
              <div class="course-reference-card__teacher">
                @if($tUser?->avatar_url)
                  <img class="course-reference-card__avatar" src="{{ $tUser->avatar_url }}" alt="" loading="lazy"
                       onerror="this.replaceWith(Object.assign(document.createElement('span'),{className:'course-reference-card__avatar course-reference-card__avatar--initials',textContent:this.dataset.initials}))"
                       data-initials="{{ $teacherInitials }}">
                @else
                  <span class="course-reference-card__avatar course-reference-card__avatar--initials" aria-hidden="true">{{ $teacherInitials }}</span>
                @endif
                <span class="course-reference-card__teacher-copy">
                  <small>Gia sư</small>
                  <strong>{{ $teacherName }}</strong>
                </span>
              </div>
              <div class="course-reference-card__divider" aria-hidden="true"></div>
              <div class="student-course-card__progress">
                <p class="student-course-card__progress-label">
                  <span>Đã học {{ $progress['completed'] }}/{{ $progress['total'] }} buổi live</span>
                  <strong>{{ $percent }}%</strong>
                </p>
                <div class="student-course-card__progress-track" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100" aria-label="Tiến độ khóa {{ $course->subject }}">
                  <div class="student-course-card__progress-fill" style="--progress:{{ $percent }}%"></div>
                </div>
              </div>
              <p class="student-course-card__next">
                @if($enrollment->status === 'pending_confirmation')
                  Chờ gia sư xác nhận · tài liệu sẽ mở sau khi được xác nhận
                @else
                  @if($ns)
                    Buổi {{ $ns->session_no }}{{ $ns->title ? ': '.$ns->title : '' }} · {{ $ns->scheduled_at->format('H:i d/m') }}
                  @else
                    Chưa có buổi sắp tới
                  @endif
                  · {{ $course->materials_total }} tài liệu
                @endif
              </p>
              <a class="course-reference-card__action" href="{{ $href }}">
                Vào học
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
              </a>
            </article>
          @endif
        @endforeach
      </div>
    @endif

    <div class="mt-6">{{ $courses->links() }}</div>
  </div>

  {{-- ==================== PANEL: LỊCH HỌC ==================== --}}
  <div id="panel-schedule" role="tabpanel" aria-labelledby="tab-schedule" class="sl-panel{{ $isSchedule ? ' is-active' : '' }}">

    {{-- Thanh điều hướng tuần --}}
    <div class="sched-toolbar" id="sched-toolbar" role="group" aria-label="Chuyển tuần">
      <div class="sched-toolbar__nav">
        <button type="button" class="btn btn--secondary btn--sm" id="sched-prev" aria-label="Tuần trước">‹ Tuần trước</button>
        <button type="button" class="btn btn--secondary btn--sm" id="sched-today">Hôm nay</button>
        <button type="button" class="btn btn--secondary btn--sm" id="sched-nextweek" aria-label="Tuần sau">Tuần sau ›</button>
      </div>
      <h2 class="sched-toolbar__label" id="sched-label" aria-live="polite"></h2>
      <ul class="sched-legend" aria-label="Chú thích trạng thái">
        <li><span class="sched-dot sched-dot--upcoming" aria-hidden="true"></span>Chưa diễn ra</li>
        <li><span class="sched-dot sched-dot--live" aria-hidden="true"></span>Đang diễn ra</li>
        <li><span class="sched-dot sched-dot--completed" aria-hidden="true"></span>Hoàn tất</li>
        <li><span class="sched-dot sched-dot--missed" aria-hidden="true"></span>Bỏ lỡ</li>
        <li><span class="sched-dot sched-dot--pending" aria-hidden="true"></span>Chờ xác nhận</li>
      </ul>
    </div>

    <div class="sched-error" id="sched-error" role="alert" hidden>
      <span id="sched-error-text"></span>
      <button type="button" class="btn btn--secondary btn--sm" id="sched-retry">Thử lại</button>
    </div>

    <div id="sched-body" aria-busy="false"></div>
  </div>
</div>

{{-- Modal chi tiết buổi (position:fixed, nằm ngoài .container) --}}
<div class="sched-modal" id="sched-modal" hidden>
  <div class="sched-modal__backdrop" data-sched-close></div>
  <div class="sched-modal__panel" role="dialog" aria-modal="true" aria-labelledby="sched-modal-title" tabindex="-1">
    <button type="button" class="sched-modal__close" data-sched-close aria-label="Đóng">×</button>
    <div id="sched-modal-body"></div>
  </div>
</div>

<script type="application/json" id="schedule-data">@json($schedulePayload)</script>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/student-home.css') }}?v={{ filemtime(public_path('css/student-home.css')) }}">
<link rel="stylesheet" href="{{ asset('css/student-schedule.css') }}">
@endpush

@push('scripts')
<script>window.GS_PAGE = { coursesUrl: @json(route('student.courses')) };</script>
<script src="{{ asset('js/gs-time.js') }}"></script>
<script src="{{ asset('js/session-rating.js') }}?v={{ filemtime(public_path('js/session-rating.js')) }}"></script>
<script src="{{ asset('js/student-schedule.js') }}?v={{ filemtime(public_path('js/student-schedule.js')) }}"></script>
<script>
/* Tab switcher: Khóa học ↔ Lịch học (segmented-control w/ sliding indicator) */
(function(){
  'use strict';
  var tabs = document.querySelectorAll('[data-sl-tab]');
  var panels = { courses: document.getElementById('panel-courses'), schedule: document.getElementById('panel-schedule') };
  var indicator = document.querySelector('.sl-tab__indicator');

  function moveIndicator(tab) {
    if (!indicator || !tab) return;
    indicator.style.left = tab.offsetLeft + 'px';
    indicator.style.width = tab.offsetWidth + 'px';
  }

  function switchTab(key) {
    tabs.forEach(function(t) {
      var on = t.dataset.slTab === key;
      t.classList.toggle('is-active', on);
      t.setAttribute('aria-selected', on ? 'true' : 'false');
      t.tabIndex = on ? 0 : -1;
    });
    Object.keys(panels).forEach(function(k) {
      if (panels[k]) panels[k].classList.toggle('is-active', k === key);
    });
    var active = document.querySelector('[data-sl-tab="' + key + '"]');
    if (active) moveIndicator(active);
    var url = new URL(window.location);
    if (key === 'schedule') url.searchParams.set('tab', 'schedule');
    else url.searchParams.delete('tab');
    history.replaceState(null, '', url);
    if (panels[key] && window.GsReveal) window.GsReveal.refresh(panels[key]);
  }

  tabs.forEach(function(t) {
    t.addEventListener('click', function() { switchTab(t.dataset.slTab); });
    t.addEventListener('keydown', function(e) {
      if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
      e.preventDefault();
      var keys = ['courses', 'schedule'];
      var idx = keys.indexOf(t.dataset.slTab);
      var next = keys[(idx + (e.key === 'ArrowRight' ? 1 : keys.length - 1)) % keys.length];
      switchTab(next);
      document.querySelector('[data-sl-tab="' + next + '"]').focus();
    });
  });

  /* popstate: đồng bộ tab khi dùng nút Back/Forward trình duyệt */
  window.addEventListener('popstate', function() {
    var p = new URLSearchParams(window.location.search);
    switchTab((p.get('tab') === 'schedule' || p.has('week')) ? 'schedule' : 'courses');
  });

  requestAnimationFrame(function() {
    var a = document.querySelector('[data-sl-tab].is-active');
    if (a) moveIndicator(a);
  });
  window.addEventListener('resize', function() {
    var a = document.querySelector('[data-sl-tab].is-active');
    if (a) moveIndicator(a);
  });
})();
</script>
@endpush
