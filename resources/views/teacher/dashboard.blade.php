@extends('layouts.app')
@section('title', 'Trang chủ | GiaSuKetNoi — Gia sư')
@section('main-class', 'main-content main-content--home th-main')
@section('body-class', 'page-wide body--teacher')
@section('content')
@php
  $teacherUser = auth()->user();
  $todayLabel = now()->locale('vi')->translatedFormat('l, d/m/Y');
  $hour = (int) now()->format('G');
  $greeting = $hour < 11 ? 'Chào buổi sáng' : ($hour < 14 ? 'Chào buổi trưa' : ($hour < 18 ? 'Chào buổi chiều' : 'Chào buổi tối'));

  $heroDesc = $stats['sessions_today'] > 0
    ? 'Hôm nay bạn có '.$stats['sessions_today'].' buổi dạy. Bấm "Bắt đầu Live" đúng giờ để buổi dạy được ghi nhận hợp lệ.'
    : 'Hôm nay bạn chưa có buổi dạy nào. Xem lịch sắp tới hoặc mở thêm lớp mới cho học viên.';

  // [nhãn, giá trị|null, chú thích nhỏ|null]
  $heroStats = [
    ['Học viên đang học', $stats['active_students'], null],
    ['Khóa học đang mở', $stats['open_courses'], null],
    ['Đánh giá tháng này', $stats['month_rating'] !== null ? number_format($stats['month_rating'], 1).' ★' : null, $stats['month_rating'] !== null ? $stats['month_rating_count'].' lượt' : null],
    ['Buổi dạy sắp tới', $stats['upcoming_sessions'], null],
  ];

  $subjectTheme = ['Toán' => 'green', 'Tiếng Anh' => 'coral', 'Lập trình' => 'blue', 'Vật lý' => 'green'];
  $themeCycle = ['green', 'blue', 'coral'];

  // Trạng thái buổi học (CourseSession::scheduleState) -> tông màu pill
  $stateTone = ['upcoming' => 'info', 'overdue' => 'warning', 'live' => 'danger', 'completed' => 'success', 'missed' => 'warning', 'cancelled' => 'neutral'];

  $initialsOf = function (?string $name): string {
    $w = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);
    return mb_strtoupper(mb_substr($w[0] ?? 'H', 0, 1).(count($w) > 1 ? mb_substr(end($w), 0, 1) : ''));
  };

  $nextSession = $upcomingSessions->first();
  $nextToday = $upcomingSessions->first(fn ($x) => $x->scheduled_at->isToday());
  $fmtRange = fn ($x) => $x->scheduled_at->format('H:i').'–'.$x->endsAt($plannedMinutes)->format('H:i');

  $notifIcons = [
    'enrollment_pending' => ['info', '<path d="M16 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"/><circle cx="9.5" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/>'],
    'live_upcoming' => ['info', '<circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2"/>'],
    'profile_approved' => ['success', '<path d="m5 12.5 4.5 4.5L19 7.5"/>'],
    'certificate_approved' => ['success', '<path d="m5 12.5 4.5 4.5L19 7.5"/>'],
    'profile_rejected' => ['danger', '<path d="M6 6l12 12M18 6 6 18"/>'],
    'certificate_rejected' => ['danger', '<path d="M6 6l12 12M18 6 6 18"/>'],
    'suspended' => ['danger', '<path d="M12 8v5M12 16.5v.5"/><circle cx="12" cy="12" r="9"/>'],
  ];
  $notifDefaultIcon = ['neutral', '<path d="M6 8a6 6 0 1 1 12 0c0 4 1.5 5.5 2 6.5H4c.5-1 2-2.5 2-6.5Z"/><path d="M9.5 18a2.5 2.5 0 0 0 5 0"/>'];
@endphp

<div class="th" id="teacher-home">
  <div class="pw-wrap">
    @include('components.flash')

    {{-- ============ HERO: đồng bộ hoàn toàn với trang chủ học sinh ============ --}}
    <section class="hero-video" aria-labelledby="th-hero-title">
      @include('partials.hero-media')

      <div class="hero-video__content">
        <span class="hero-video__eyebrow">{{ $greeting }}, <span data-user-name>{{ $teacherUser->full_name }}</span> · {{ $todayLabel }}</span>
        <h1 class="hero-video__title" id="th-hero-title">
          <span>Lớp học hôm nay</span>
          <span>của bạn.</span>
        </h1>
        <p class="hero-video__desc">{{ $heroDesc }}</p>
        <div class="hero-video__actions">
          <a href="{{ route('teacher.courses.index') }}" class="hero-btn hero-btn--primary">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true"><path d="M8 5.5v13l11-6.5-11-6.5Z"/></svg>
            Xem buổi live sắp tới
          </a>
          <button type="button" class="hero-btn hero-btn--glass" data-open-course-register-modal>Đăng ký môn dạy</button>
        </div>
      </div>

      <dl class="hero-stats" aria-label="Thống kê giảng dạy">
        @foreach($heroStats as [$label, $value, $note])
          <div class="hero-stats__item">
            <dt class="hero-stats__label">{{ $label }}</dt>
            @if($value === null)
              <dd class="hero-stats__value th-stat--empty">Chưa có dữ liệu</dd>
            @else
              <dd class="hero-stats__value">{{ $value }}@if($note) <small>{{ $note }}</small>@endif</dd>
            @endif
          </div>
        @endforeach
      </dl>
    </section>

    {{-- ============ DẢI VIỆC CẦN LÀM: glass cards nổi trên nền sau hero ============ --}}
    <section class="th-pulse" aria-label="Việc cần làm hôm nay">
      <a class="th-tile th-tile--today" href="#th-calendar-anchor">
        <span class="th-tile__label">Hôm nay</span>
        <strong class="th-tile__value">{{ $stats['sessions_today'] }} <small>buổi dạy</small></strong>
        <span class="th-tile__hint">
          @if($nextToday)Tiếp theo: {{ $nextToday->course?->subject ?: 'Khóa học' }} · {{ $fmtRange($nextToday) }}
          @elseif($stats['sessions_today'] > 0)Các buổi hôm nay đang chờ bạn bắt đầu Live.
          @else Không có buổi nào. Bạn có thể nghỉ ngơi hoặc mở thêm lớp.@endif
        </span>
      </a>
      <a class="th-tile th-tile--pending{{ $stats['pending_students'] > 0 ? ' is-attention' : '' }}" href="#th-students">
        <span class="th-tile__label">Chờ bạn xác nhận</span>
        <strong class="th-tile__value">{{ $stats['pending_students'] }} <small>học viên</small></strong>
        <span class="th-tile__hint">{{ $stats['pending_students'] > 0 ? 'Xác nhận trước khi lớp bắt đầu để học viên kịp tham gia.' : 'Chưa có đơn đăng ký nào cần xử lý.' }}</span>
      </a>
      <a class="th-tile th-tile--next" href="{{ $nextSession ? route('teacher.courses.show', $nextSession->course_id) : route('teacher.courses.index') }}">
        <span class="th-tile__label">Buổi kế tiếp</span>
        @if($nextSession)
          <strong class="th-tile__value th-tile__value--text">{{ $nextSession->scheduled_at->isToday() ? 'Hôm nay' : $nextSession->scheduled_at->locale('vi')->translatedFormat('l, d/m') }} · {{ $nextSession->scheduled_at->format('H:i') }}</strong>
          <span class="th-tile__hint">{{ $nextSession->course?->subject ?: 'Khóa học' }}, buổi {{ $nextSession->session_no }}</span>
        @else
          <strong class="th-tile__value th-tile__value--text">Chưa có lịch</strong>
          <span class="th-tile__hint">Đăng ký môn dạy để thêm buổi live mới.</span>
        @endif
      </a>
    </section>

    {{-- ============ BỐ CỤC 2 CỘT: lớp dạy + học viên | lịch dạy ============ --}}
    <div class="th-layout">
      <div class="th-col-main">

        {{-- ---- 1. Danh sách các lớp dạy của bạn ---- --}}
        <section class="th-section" aria-labelledby="th-classes-title" id="my-classes">
          <div class="th-section__head">
            <div>
              <h2 class="th-section__title" id="th-classes-title">Danh sách các lớp dạy của bạn</h2>
              <p class="th-section__subtitle">
                @if($totalCourses > $myCourses->count())
                  Hiển thị {{ $myCourses->count() }} trên {{ $totalCourses }} lớp, ưu tiên các lớp đang mở nhận học viên.
                @else
                  Các lớp bạn đang phụ trách và số học viên của từng lớp.
                @endif
              </p>
            </div>
            <a href="{{ route('teacher.courses.index') }}" class="th-link">Quản lý tất cả lớp →</a>
          </div>

          @if($myCourses->isEmpty())
            <div class="th-empty">
              <span class="th-empty__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v15H6.5A2.5 2.5 0 0 0 4 20.5v-15Z"/><path d="M4 20.5A2.5 2.5 0 0 0 6.5 23H20"/></svg>
              </span>
              @if($canTeach)
                <p class="th-empty__text">Bạn chưa có lớp nào. Đăng ký môn dạy để bắt đầu nhận học viên.</p>
                <button type="button" class="th-btn th-btn--primary" data-open-course-register-modal>Đăng ký môn dạy đầu tiên</button>
              @else
                <p class="th-empty__text">Hồ sơ gia sư của bạn chưa được duyệt nên chưa thể mở lớp. Sau khi Admin duyệt, bạn có thể đăng ký môn dạy tại đây.</p>
              @endif
            </div>
          @else
            <div class="th-grid th-grid--classes">
              @foreach($myCourses as $i => $course)
                @php
                  $tone = $subjectTheme[$course->subject] ?? $themeCycle[$i % 3];
                  $percent = $course->num_live_sessions ? (int) round($course->completed_sessions / $course->num_live_sessions * 100) : 0;
                  $published = $course->status === 'published';
                  $badgeTone = $published ? 'success' : ($course->reviewState() === 'pending_approval' ? 'warning' : 'neutral');
                @endphp
                <article class="th-cc th-cc--{{ $tone }}">
                  <div class="th-cc__banner">
                    @if($course->thumbnail_url)
                      <img src="{{ $course->thumbnail_url }}" alt="" loading="lazy" onerror="this.remove()">
                    @endif
                    @include('partials.subject-art', ['subject' => $course->subject])
                    <span class="th-pill th-pill--{{ $badgeTone }} th-cc__status">{{ $course->reviewBadge()[1] }}</span>
                  </div>
                  <div class="th-cc__body">
                    <h3 class="th-cc__title"><a class="th-cc__link" href="{{ route('teacher.courses.show', $course) }}">{{ $course->subject }}</a></h3>
                    <p class="th-cc__meta">
                      <span><strong>{{ $course->active_count }}</strong> học viên đang học</span>
                      @if($course->pending_count)<span class="th-cc__pending">{{ $course->pending_count }} chờ xác nhận</span>@endif
                    </p>
                    <div class="th-progress-wrap">
                      <p class="th-progress-label"><span>Đã live {{ $course->completed_sessions }}/{{ $course->num_live_sessions }} buổi</span><strong>{{ $percent }}%</strong></p>
                      <div class="th-progress" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100" aria-label="Tiến độ lớp {{ $course->subject }}">
                        <div class="th-progress__fill" style="--w:{{ $percent }}%"></div>
                      </div>
                    </div>
                  </div>
                  <div class="th-cc__foot">
                    <span class="th-cc__cap">{{ $course->max_students ? 'Tối đa '.$course->max_students.' học viên' : 'Không giới hạn học viên' }}</span>
                    <span class="th-btn th-btn--sm th-btn--soft" aria-hidden="true">Quản lý lớp</span>
                  </div>
                </article>
              @endforeach
            </div>
          @endif
        </section>

        {{-- ---- 2. Học viên của bạn: chờ xác nhận + đang học (chỉ tên, ảnh, lớp; không lộ email/SĐT) ---- --}}
        <section class="th-section" aria-labelledby="th-students-title" id="th-students">
          <div class="th-section__head">
            <div>
              <h2 class="th-section__title" id="th-students-title">Học viên của bạn</h2>
              <p class="th-section__subtitle">Đơn đăng ký đang chờ bạn xác nhận và học viên đang theo học. Bấm vào thẻ để mở lớp tương ứng.</p>
            </div>
          </div>

          @if($pendingStudents->isEmpty() && $activeStudents->isEmpty())
            <div class="th-empty">
              <p class="th-empty__text">Chưa có học viên nào đăng ký lớp của bạn. Khi có học viên, thông tin sẽ hiện tại đây.</p>
            </div>
          @else
            @if($pendingStudents->isNotEmpty())
              <h3 class="th-subhead th-subhead--attention">Chờ bạn xác nhận ({{ $stats['pending_students'] }})</h3>
              <ul class="th-grid th-grid--students">
                @foreach($pendingStudents as $e)
                  <li>
                    <a class="th-stu th-stu--pending" href="{{ route('teacher.courses.show', $e->course_id) }}">
                      @if($e->student?->avatar_url)
                        <img class="th-stu__avatar" src="{{ $e->student->avatar_url }}" alt="" loading="lazy" width="44" height="44" onerror="this.replaceWith(Object.assign(document.createElement('span'),{className:'th-stu__avatar th-stu__avatar--initials',textContent:this.dataset.i}))" data-i="{{ $initialsOf($e->student->full_name) }}">
                      @else
                        <span class="th-stu__avatar th-stu__avatar--initials" aria-hidden="true">{{ $initialsOf($e->student?->full_name) }}</span>
                      @endif
                      <span class="th-stu__info">
                        <span class="th-stu__name">{{ $e->student?->full_name ?: 'Học viên' }}</span>
                        <span class="th-stu__course">{{ $e->course?->subject }}</span>
                      </span>
                      <span class="th-pill th-pill--warning">Chờ xác nhận</span>
                    </a>
                  </li>
                @endforeach
              </ul>
            @endif
            @if($activeStudents->isNotEmpty())
              <h3 class="th-subhead">Đang học</h3>
              <ul class="th-grid th-grid--students">
                @foreach($activeStudents as $e)
                  <li>
                    <a class="th-stu" href="{{ route('teacher.courses.show', $e->course_id) }}">
                      @if($e->student?->avatar_url)
                        <img class="th-stu__avatar" src="{{ $e->student->avatar_url }}" alt="" loading="lazy" width="44" height="44" onerror="this.replaceWith(Object.assign(document.createElement('span'),{className:'th-stu__avatar th-stu__avatar--initials',textContent:this.dataset.i}))" data-i="{{ $initialsOf($e->student->full_name) }}">
                      @else
                        <span class="th-stu__avatar th-stu__avatar--initials" aria-hidden="true">{{ $initialsOf($e->student?->full_name) }}</span>
                      @endif
                      <span class="th-stu__info">
                        <span class="th-stu__name">{{ $e->student?->full_name ?: 'Học viên' }}</span>
                        <span class="th-stu__course">{{ $e->course?->subject }}</span>
                      </span>
                      <span class="th-pill th-pill--success">Đang học</span>
                    </a>
                  </li>
                @endforeach
              </ul>
            @endif
          @endif
        </section>
      </div>

      {{-- ---- Cột phụ: calendar (bấm ngày xem chi tiết ngay bên dưới) + lịch dạy sắp tới ---- --}}
      <aside class="th-col-aside" aria-label="Lịch dạy" id="th-calendar-anchor">
        <section class="th-card th-cal" id="th-cal" aria-labelledby="th-cal-title">
          <div class="th-cal__head">
            <h2 class="th-card__title" id="th-cal-title">Lịch dạy</h2>
            <div class="th-cal__nav">
              <button type="button" class="th-iconbtn" data-cal-prev aria-label="Tháng trước">‹</button>
              <button type="button" class="th-iconbtn" data-cal-next aria-label="Tháng sau">›</button>
            </div>
          </div>
          <div class="th-cal__sub">
            <strong class="th-cal__month" data-cal-label aria-live="polite">{{ now()->locale('vi')->translatedFormat('F Y') }}</strong>
            <button type="button" class="th-link th-link--btn" data-cal-today>Hôm nay</button>
          </div>
          <div class="th-cal__weekdays" aria-hidden="true"><span>T2</span><span>T3</span><span>T4</span><span>T5</span><span>T6</span><span>T7</span><span>CN</span></div>
          <div class="th-cal__grid" data-cal-grid role="grid" aria-label="Lịch dạy theo tháng">
            <p class="th-muted th-cal__loading">Đang tải lịch…</p>
          </div>
          <ul class="th-cal__legend" aria-label="Chú thích">
            <li><span class="th-cal__key th-cal__key--upcoming" aria-hidden="true"></span>Sắp diễn ra</li>
            <li><span class="th-cal__key th-cal__key--live" aria-hidden="true"></span>Đang live</li>
            <li><span class="th-cal__key th-cal__key--done" aria-hidden="true"></span>Đã hoàn tất</li>
            <li><span class="th-cal__key th-cal__key--missed" aria-hidden="true"></span>Bỏ lỡ</li>
          </ul>
          <p class="th-cal__hint">Số nhỏ ở góc ô là số buổi trong ngày.</p>
          <p class="th-cal__error" data-cal-error hidden>Không tải được lịch của tháng này. <button type="button" class="th-link th-link--btn" data-cal-retry>Thử lại</button></p>

          <div class="th-day" data-cal-detail aria-live="polite">
            <p class="th-muted">Chọn một ngày trên lịch để xem giờ dạy và môn học.</p>
          </div>
        </section>

        <section class="th-card th-upcoming" id="th-upcoming" aria-labelledby="th-upcoming-title">
          <div class="th-upcoming__head">
            <h2 class="th-card__title" id="th-upcoming-title">Lịch dạy sắp tới</h2>
          </div>
          @if($upcomingSessions->isEmpty())
            <div class="th-empty th-empty--sm">
              <p class="th-empty__text">Bạn chưa có buổi dạy nào sắp tới.</p>
            </div>
          @else
            <ul class="th-sess-list">
              @foreach($upcomingSessions as $s)
                @php $st = $s->scheduleState(); @endphp
                <li>
                  <a class="th-sess" href="{{ route('teacher.courses.show', $s->course_id) }}">
                    <span class="th-sess__date" aria-hidden="true"><b>{{ $s->scheduled_at->format('d') }}</b><small>Th{{ $s->scheduled_at->format('n') }}</small></span>
                    <span class="th-sess__info">
                      <span class="th-sess__title">{{ $s->course?->subject ?: 'Khóa học' }}</span>
                      <span class="th-sess__sub">Buổi {{ $s->session_no }}{{ $s->title ? ': '.$s->title : '' }}</span>
                      <span class="th-sess__time">{{ $s->scheduled_at->isToday() ? 'Hôm nay' : $s->scheduled_at->locale('vi')->translatedFormat('l') }} · {{ $fmtRange($s) }}</span>
                    </span>
                    <span class="th-pill th-pill--{{ $stateTone[$st] ?? 'neutral' }}">{{ \App\Models\CourseSession::scheduleStateLabel($st) }}</span>
                  </a>
                </li>
              @endforeach
            </ul>
          @endif
          <a href="{{ route('teacher.courses.index') }}" class="th-link th-upcoming__all">Xem tất cả buổi học →</a>
        </section>
      </aside>
    </div>

    {{-- ============ GIA SƯ: gộp nổi bật + danh sách, hiện 10 đầu, nút xem thêm ============ --}}
    @php
      $allTutors = $featuredTutors->merge($tutorList)->unique('id');
      $visibleTutors = $allTutors->take(10);
      $hiddenTutors  = $allTutors->skip(10);
    @endphp
    <section class="th-section th-section--wide" aria-labelledby="th-tutors-title" id="featured-tutors">
      <div class="th-section__head">
        <div>
          <h2 class="th-section__title" id="th-tutors-title">Gia sư nổi bật</h2>
          <p class="th-section__subtitle">Xếp theo điểm sao trung bình tháng này. Bấm vào gia sư để xem hồ sơ chi tiết.</p>
        </div>
        <a href="{{ route('tutors.index', ['sort' => 'rating']) }}" class="th-link">Xem tất cả gia sư →</a>
      </div>

      @if($allTutors->isEmpty())
        <div class="th-empty">
          <p class="th-empty__text">Tháng này chưa có gia sư nào nhận được đánh giá.</p>
        </div>
      @else
        <div class="th-grid th-grid--tutors" id="th-tutor-grid">
          {{-- 10 gia sư đầu: luôn hiển thị --}}
          @foreach($visibleTutors as $tutor)
            @include('partials.tutor-directory-card', [
              'tutor'       => $tutor,
              'ownTeacherId'=> $viewer['ownTeacherId'],
              'rank'        => $loop->iteration,
            ])
          @endforeach

          {{-- Phần còn lại: ẩn, chờ nút "Xem thêm" --}}
          @foreach($hiddenTutors as $tutor)
            <div class="th-tutor-extra" style="display:none" aria-hidden="true">
              @include('partials.tutor-directory-card', [
                'tutor'       => $tutor,
                'ownTeacherId'=> $viewer['ownTeacherId'],
              ])
            </div>
          @endforeach
        </div>

        @if($hiddenTutors->isNotEmpty())
          <p class="th-more">
            <button type="button" class="th-btn th-btn--ghost" id="th-show-more-tutors">
              <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12l7 7 7-7"/></svg>
              Xem thêm {{ $hiddenTutors->count() }} gia sư
            </button>
          </p>
        @endif
      @endif
    </section>

    {{-- ============ THÔNG BÁO GẦN ĐÂY (đồng bộ với khối thông báo của trang chủ học sinh) ============ --}}
    <section class="th-section th-section--last" aria-labelledby="th-notif-title" id="teacher-notifications">
      <div class="th-section__head">
        <div>
          <h2 class="th-section__title" id="th-notif-title">Thông báo gần đây</h2>
          <p class="th-section__subtitle">
            @if($unreadNotificationsCount > 0)
              Bạn có <strong id="th-unread-count">{{ $unreadNotificationsCount }}</strong> thông báo chưa đọc.
            @else
              Bạn đã xem hết thông báo.
            @endif
          </p>
        </div>
        <div class="th-section__actions">
          @if($notifications->isNotEmpty())
            <button type="button" class="th-link th-link--btn" data-th-mark-all @if($unreadNotificationsCount === 0) hidden @endif>Đánh dấu tất cả đã đọc</button>
          @endif
          <button type="button" class="th-link th-link--btn" data-th-open-bell>Xem tất cả thông báo →</button>
        </div>
      </div>

      @if($notifications->isEmpty())
        <div class="th-empty">
          <span class="th-empty__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 1 1 12 0c0 4 1.5 5.5 2 6.5H4c.5-1 2-2.5 2-6.5Z"/><path d="M9.5 18a2.5 2.5 0 0 0 5 0"/></svg>
          </span>
          <p class="th-empty__text">Bạn chưa có thông báo nào.</p>
        </div>
      @else
        <ul class="th-notifs" id="th-notif-list">
          @foreach($notifications as $n)
            @php
              [$nTone, $nIcon] = $notifIcons[\Illuminate\Support\Str::after($n->type, '.')] ?? $notifDefaultIcon;
              $isUnread = $n->read_at === null;
            @endphp
            <li class="th-notif{{ $isUnread ? ' is-unread' : '' }}" data-th-notif data-id="{{ $n->id }}" data-unread="{{ $isUnread ? 1 : 0 }}">
              @if($n->link_url)
                <a class="th-notif__main" href="{{ $n->link_url }}" data-th-notif-link>
              @else
                <div class="th-notif__main">
              @endif
                <span class="th-notif__icon th-notif__icon--{{ $nTone }}" aria-hidden="true">
                  <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">{!! $nIcon !!}</svg>
                </span>
                <span class="th-notif__content">
                  <span class="th-notif__title">{{ $n->title }}</span>
                  @if($n->body)<span class="th-notif__body">{{ $n->body }}</span>@endif
                  <time class="th-notif__time" datetime="{{ $n->created_at->toIso8601String() }}" title="{{ $n->created_at->format('d/m/Y H:i') }}">{{ $n->created_at->locale('vi')->diffForHumans() }}</time>
                </span>
                <span class="th-notif__state">{{ $isUnread ? 'Chưa đọc' : 'Đã đọc' }}</span>
              @if($n->link_url)
                </a>
              @else
                </div>
              @endif
            </li>
          @endforeach
        </ul>
      @endif
    </section>
  </div>
</div>

{{-- Dữ liệu thật cho calendar: tháng hiện tại do server nhúng sẵn, tháng khác JS xin GET /api/teacher/sessions/calendar --}}
<script type="application/json" id="th-calendar-data">@json(['month' => $calendarMonth, 'today' => now()->format('Y-m-d'), 'sessions' => $calendarSessions])</script>

@include('partials.tutor-panel', ['viewer' => $viewer])
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/page-wide.css') }}">
<link rel="stylesheet" href="{{ asset('css/tutor-card.css') }}">
<link rel="stylesheet" href="{{ asset('css/teacher-home.css') }}">
@endpush

@push('scripts')
<script src="{{ asset('js/teacher-home.js') }}"></script>
<script>
/* ---- Nút "Xem thêm gia sư" ---- */
(function () {
  var btn = document.getElementById('th-show-more-tutors');
  if (!btn) return;
  btn.addEventListener('click', function () {
    var extras = document.querySelectorAll('.th-tutor-extra');
    extras.forEach(function (el) {
      el.style.display = '';
      el.removeAttribute('aria-hidden');
      /* Chuyển nội dung con ra ngoài wrapper rồi xóa wrapper để grid layout đúng */
      var parent = el.parentNode;
      while (el.firstChild) parent.insertBefore(el.firstChild, el);
      parent.removeChild(el);
    });
    btn.closest('.th-more').remove();
  });
})();
</script>
@endpush
