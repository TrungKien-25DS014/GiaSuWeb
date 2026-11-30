@extends('layouts.app')
@section('title', 'Trang chủ | Học Trực Tuyến & Kết Nối Gia Sư')
@section('body-class', 'body--student')
@section('main-class', 'main-content main-content--home sh-main')
@section('content')
@php
  $student = auth()->user();
  $todayLabel = now()->locale('vi')->translatedFormat('l, d/m/Y');
  $hour = (int) now()->format('G');
  $greeting = $hour < 11 ? 'Chào buổi sáng' : ($hour < 14 ? 'Chào buổi trưa' : ($hour < 18 ? 'Chào buổi chiều' : 'Chào buổi tối'));

  $studyTime = $weeklyStudyMinutes >= 60
    ? intdiv($weeklyStudyMinutes, 60).' giờ'.($weeklyStudyMinutes % 60 ? ' '.($weeklyStudyMinutes % 60).' phút' : '')
    : $weeklyStudyMinutes.' phút';

  // Thẻ thống kê: [màu, nhãn, giá trị|null, đơn vị, icon]
  $stats = [
    ['green', 'Khóa học đang học', $activeCoursesCount, null,
      '<path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v15H6.5A2.5 2.5 0 0 0 4 20.5v-15Z"/><path d="M4 20.5A2.5 2.5 0 0 0 6.5 23H20"/>'],
    ['blue', 'Thời gian học tuần này', $studyTime, null,
      '<circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2M9 2h6"/>'],
    ['coral', 'Chuỗi hiện tại', $studyStreakDays, 'ngày',
      '<path d="M12.1 2.3c.6 3.3 4.1 5 4.1 9.1 1.1-.8 1.6-1.8 1.7-3.1 2.2 2.1 3.8 4.6 3.8 7.3a9.7 9.7 0 0 1-19.4 0c0-3.8 2.2-6.8 5-9.2-.1 2.2.3 3.8 1.4 4.8 1.4-2.7 2-5.6 3.4-8.9Z"/>'],
  ];

  $subjectTheme = ['Toán' => 'green', 'Tiếng Anh' => 'coral', 'Lập trình' => 'blue', 'Vật lý' => 'green'];
  $themeCycle = ['green', 'blue', 'coral'];
  $statusBadge = [
    'pending_confirmation' => ['sh-pill--warning', 'Chờ gia sư xác nhận'],
    'active' => ['sh-pill--success', 'Đang học'], 'completed' => ['sh-pill--success', 'Hoàn tất'],
    'abandoned' => ['sh-pill--warning', 'Nghỉ ngang'],
  ];

  $notifIcons = [
    'enrollment_confirmed' => ['success', '<path d="m5 12.5 4.5 4.5L19 7.5"/>'],
    'enrollment_rejected' => ['danger', '<path d="M6 6l12 12M18 6 6 18"/>'],
    'achievement_approved' => ['success', '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9L12 3Z"/>'],
    'achievement_rejected' => ['danger', '<path d="M12 8v5M12 16.5v.5"/><circle cx="12" cy="12" r="9"/>'],
    'live_started' => ['info', '<circle cx="12" cy="12" r="3"/><path d="M7.5 7.5a6.4 6.4 0 0 0 0 9M16.5 7.5a6.4 6.4 0 0 1 0 9"/>'],
    'live_upcoming' => ['info', '<circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2"/>'],
    'recording_ready' => ['info', '<rect x="3" y="6" width="13" height="12" rx="2.5"/><path d="m16 10.5 5-3v9l-5-3"/>'],
  ];
  $notifDefaultIcon = ['neutral', '<path d="M6 8a6 6 0 1 1 12 0c0 4 1.5 5.5 2 6.5H4c.5-1 2-2.5 2-6.5Z"/><path d="M9.5 18a2.5 2.5 0 0 0 5 0"/>'];
@endphp

<div class="sh" id="student-home">

  {{-- ============ KHU VỰC 2: BANNER CHÀO MỪNG + THỐNG KÊ ============ --}}
  <section class="hero-video" aria-labelledby="sh-hero-title">
    @php
      $heroMp4 = file_exists(public_path('videos/hero.mp4'));
      $heroWebm = file_exists(public_path('videos/hero.webm'));
      $heroPoster = file_exists(public_path('images/hero-poster.png'));
    @endphp
    @if($heroMp4 || $heroWebm)
      <video class="hero-video__media" autoplay muted loop playsinline preload="metadata"
             @if($heroPoster) poster="{{ asset('images/hero-poster.png') }}" @endif aria-hidden="true">
        @if($heroWebm)<source src="{{ asset('videos/hero.webm') }}" type="video/webm">@endif
        @if($heroMp4)<source src="{{ asset('videos/hero.mp4') }}" type="video/mp4">@endif
      </video>
    @elseif($heroPoster)
      <img class="hero-video__media" src="{{ asset('images/hero-poster.png') }}" alt="" aria-hidden="true">
    @endif

    <div class="hero-video__content">
      <span class="hero-video__eyebrow">{{ $greeting }}, {{ $student->full_name }} · {{ $todayLabel }}</span>
      <h1 class="hero-video__title" id="sh-hero-title">
        <span>Học một chút hôm nay.</span>
        <span>Giỏi hơn mỗi ngày.</span>
      </h1>
      <p class="hero-video__desc">Mỗi buổi học nhỏ hôm nay là một bước tiến vững chắc cho ngày mai. Giữ nhịp học đều đặn nhé!</p>
      <div class="hero-video__actions">
        @if($continueTarget)
          <a href="{{ route('student.courses.show', $continueTarget->id) }}" class="hero-btn hero-btn--primary" id="sh-continue-btn">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true"><path d="M8 5.5v13l11-6.5-11-6.5Z"/></svg>
            Tiếp tục học
          </a>
          <span class="sh-hero__hint">{{ $continueTarget->course->subject }}</span>
        @else
          <a href="{{ route('student.courses') }}" class="hero-btn hero-btn--primary" id="sh-continue-btn">Khám phá khóa học <span aria-hidden="true">→</span></a>
        @endif
        <a href="{{ route('student.schedule') }}" class="hero-btn hero-btn--glass">Xem thời khóa biểu</a>
        <a href="#teacher-map" class="hero-btn hero-btn--glass">Khám phá gia sư</a>
      </div>
    </div>

    <dl class="hero-stats hero-stats--glass" aria-label="Thống kê học tập" data-reveal="fade-up">
      @foreach($stats as [$tone, $label, $value, $unit, $icon])
        <div class="hero-stats__item">
          <dt class="hero-stats__label">{{ $label }}</dt>
          @if($value === null)
            <dd class="hero-stats__value sh-hero-stats__value--empty">Chưa có dữ liệu</dd>
          @else
            <dd class="hero-stats__value">{{ $value }}@if($unit) <small>{{ $unit }}</small>@endif</dd>
          @endif
        </div>
      @endforeach
    </dl>
  </section>

  <div class="container">
  @include('components.flash')

  {{-- ============ KHU VỰC 3: VƯỜN HỌC TẬP ============ --}}
  @php
    $progress = $learningProgress;
    $stageNumber = str_pad((string) ($progress['stage_index'] + 1), 2, '0', STR_PAD_LEFT);
    $plantLevel = $progress['stage_index'] + 1;
    $plantImage = match ($plantLevel) {
      1 => 'lv2.png',
      2 => 'lv1.png',
      default => 'lv3.png',
    };
  @endphp
  <section class="sh-section sh-garden" id="learning-garden" aria-labelledby="garden-heading">
    <div class="sh-section__head" data-reveal="fade-up">
      <div>
        <h2 class="sh-section__title" id="garden-heading">Vườn học tập</h2>
      </div>
    </div>

    <div class="sh-garden__layout">
      <div class="sh-garden__details">
        <article class="sh-garden__streak-card" aria-label="Chuỗi ngày điểm danh">
          <div class="sh-garden__streak-summary">
            <span class="sh-garden__flame" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="32" height="32" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12.2 3.2c.2 3.1-1.1 4.5-2.3 6.2-1.3 1.8-2.1 3.4-2.1 5.3a6.2 6.2 0 0 0 12.4 0c0-3.6-2.4-6.1-5.5-9.4-.2 2-.9 3.1-1.8 3.9-.1-2.1-.3-4-0.7-6Z"/><path d="M12 18.8c1.4 0 2.5-1.1 2.5-2.5 0-1-.7-1.9-1.7-3.1-.3 1-.7 1.6-1.4 2.2-.7.6-1.1 1.2-1.1 1.9 0 .8.8 1.5 1.7 1.5Z"/></svg>
            </span>
            <p class="sh-garden__streak-count">
              <strong>{{ $progress['streak_days'] }}</strong>
              <span>ngày điểm danh<br>liên tiếp</span>
            </p>
          </div>
          <p class="sh-garden__message">
            @if($progress['checked_in_today'])
              Bạn đã điểm danh hôm nay. Hẹn bạn ngày mai!
            @elseif($progress['streak_broken'])
              Bạn đã bỏ lỡ hôm qua; chuỗi cũ đã kết thúc. Điểm danh hôm nay để bắt đầu lại.
            @elseif($progress['streak_days'] > 0)
              Điểm danh hôm nay để giữ chuỗi của bạn.
            @else
              Điểm danh hôm nay để bắt đầu chuỗi của bạn.
            @endif
          </p>
          <ol class="sh-garden__week" aria-label="Ngày đã điểm danh trong tuần này">
            @foreach($progress['week_activity'] as $day)
              <li class="{{ $day['completed'] ? 'is-complete' : '' }}{{ $day['is_today'] ? ' is-today' : '' }}"
                  aria-label="{{ $day['label'] }}{{ $day['completed'] ? ': đã điểm danh' : ': chưa điểm danh' }}{{ $day['is_today'] ? ', hôm nay' : '' }}">
                <span>{{ $day['label'] }}</span><i aria-hidden="true"></i><small aria-hidden="true">{{ $day['is_today'] ? 'Hôm nay' : '' }}</small>
              </li>
            @endforeach
          </ol>
          <form class="sh-garden__checkin" method="POST" action="{{ route('student.check-in') }}">
            @csrf
            <button type="submit" class="sh-garden__checkin-button" @disabled(! $canCheckIn)>
              @if($progress['checked_in_today'])
                Đã điểm danh
              @else
                Điểm danh
              @endif
            </button>
          </form>
        </article>
      </div>

      <aside class="sh-garden__plant-card" aria-label="Cây học tập: {{ $progress['current_stage'] }}">
        <span class="sh-garden__plant-glow" aria-hidden="true"></span>
        <span class="sh-garden__sparkles" aria-hidden="true">
          <i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i>
        </span>
        <p class="sh-garden__plant-stage">Giai đoạn {{ $stageNumber }}</p>
        <h3>{{ $progress['current_stage'] }}</h3>
        <img
          class="sh-garden__plant sh-garden__plant--level-{{ $plantLevel }}"
          src="{{ asset('images/garden/'.$plantImage) }}"
          alt="Cây sách học tập ở cấp độ {{ $plantLevel }}"
          loading="lazy"
          decoding="async"
        >
        <span class="sh-garden__plant-caption">Mỗi lần điểm danh giúp cây lớn thêm</span>
      </aside>
    </div>
  </section>

  {{-- ============ KHU VỰC 4: GIA SƯ GỢI Ý (nổi bật trước, cùng kiểu card /tutors) ============ --}}
  <section class="sh-section" id="teacher-map" aria-labelledby="tutors-grid-heading">
    <div class="sh-section__head" data-reveal="fade-up">
      <div>
        <h2 class="sh-section__title" id="tutors-grid-heading">Gia sư dành cho bạn</h2>
        <p class="sh-section__subtitle">Gia sư nổi bật được ưu tiên cùng các hồ sơ công khai khác.</p>
      </div>
      <a href="{{ route('tutors.index') }}" class="sh-link">Xem tất cả gia sư →</a>
    </div>

    @if($tutors->isEmpty())
      <div class="sh-empty">
        <p class="sh-empty__text">Chưa có gia sư nào được hiển thị công khai.</p>
      </div>
    @else
      <div class="ts-page ts-library">
        <ul class="tc-grid ts-grid" id="home-tutor-grid" role="list">
          @foreach($tutors as $i => $tutor)
            @include('partials.tutor-scholar-card', ['tutor' => $tutor, 'delay' => ($i % 5) * 70])
          @endforeach
        </ul>
      </div>
    @endif
  </section>

  {{-- ============ KHU VỰC 5: TIẾP NỐI HÀNH TRÌNH HỌC TẬP ============ --}}
  <section class="sh-section" aria-labelledby="journey-heading" id="my-courses">
    <div class="sh-section__head" data-reveal="fade-up">
      <div>
        <h2 class="sh-section__title" id="journey-heading">Tiếp nối hành trình học tập</h2>
        <p class="sh-section__subtitle">Một chút tập trung, thật nhiều tiến bộ.</p>
      </div>
    </div>

    @php
      $initialCards = 5; // 1 hàng trên màn hình rộng; phần còn lại mở bằng "Xem tất cả"
      $activeTab = $suggestedCourses->isEmpty() && $learning->isNotEmpty() ? 'learning' : 'suggested';
    @endphp

    <div class="sh-ctabs">
      <div class="sh-ctabs__list" role="tablist" aria-label="Khóa học của tôi">
        <button type="button" class="sh-ctab{{ $activeTab === 'suggested' ? ' is-active' : '' }}" role="tab" id="sh-tab-suggested"
                aria-controls="sh-panel-suggested" aria-selected="{{ $activeTab === 'suggested' ? 'true' : 'false' }}" data-sh-tab="suggested">Khóa học gợi ý</button>
        <button type="button" class="sh-ctab{{ $activeTab === 'learning' ? ' is-active' : '' }}" role="tab" id="sh-tab-learning"
                aria-controls="sh-panel-learning" aria-selected="{{ $activeTab === 'learning' ? 'true' : 'false' }}" data-sh-tab="learning">Đang học (<span data-sh-learning-count>{{ $learning->count() }}</span>)</button>
      </div>
      <button type="button" class="sh-link sh-link--btn sh-ctabs__all" data-sh-toggle-all aria-expanded="false" hidden>Xem tất cả</button>
    </div>

    @if($pendingCoursesCount > 0)
      <p class="sh-cnote">Bạn có {{ $pendingCoursesCount }} khóa đang chờ gia sư xác nhận. <a class="sh-link" href="{{ route('student.courses', ['enrolled' => 'yes']) }}">Xem trạng thái →</a></p>
    @endif

    {{-- ---- Panel: Khóa học gợi ý ---- --}}
    <div class="sh-cpanel{{ $activeTab === 'suggested' ? ' is-active' : '' }}" id="sh-panel-suggested" role="tabpanel" aria-labelledby="sh-tab-suggested" data-sh-panel="suggested" data-initial="{{ $initialCards }}">
      <h3 class="sh-cpanel__nojs-title">Khóa học gợi ý</h3>
      @if($suggestedCourses->isEmpty())
        <div class="sh-empty">
          <p class="sh-empty__text">Hiện chưa có khóa học mới nào để gợi ý cho bạn.</p>
        </div>
      @else
        <div class="sh-cgrid" id="suggested-courses-grid">
          @foreach($suggestedCourses as $i => $course)
            @php
              $tUser = $course->teacher?->user;
              $tone = $subjectTheme[$course->subject] ?? $themeCycle[$i % 3];
              $rating = (float) ($course->teacher?->rating_avg_month ?? 0);
              $seatsLeft = $course->max_students === null ? null : max(0, $course->max_students - $course->seats_taken);
              $detailUrl = route('student.dashboard', ['teacher_id' => $course->teacher_id]).'#teacher-map';
            @endphp
            @include('partials.course-reference-card', [
              'course' => $course,
              'teacherUser' => $tUser,
              'rating' => $rating,
              'seatsLeft' => $seatsLeft,
              'linkHref' => $detailUrl,
              'actionType' => 'enroll',
              'actionText' => 'Đăng ký ngay',
              'actionDisabled' => $seatsLeft !== null && $seatsLeft <= 0,
              'cardClass' => 'sh-cc sh-cc--'.$tone.($i >= $initialCards ? ' is-extra' : ''),
              'revealDelay' => ($i % 4) * 90,
            ])
          @endforeach
        </div>
        @if($suggestedHasMore)
          <p class="sh-cnote sh-cnote--end"><a class="sh-link" href="{{ route('student.courses', ['enrolled' => 'no']) }}">Xem thêm các khóa học khác →</a></p>
        @endif
      @endif
    </div>

    {{-- ---- Panel: Đang học ---- --}}
    <div class="sh-cpanel{{ $activeTab === 'learning' ? ' is-active' : '' }}" id="sh-panel-learning" role="tabpanel" aria-labelledby="sh-tab-learning" data-sh-panel="learning" data-initial="{{ $initialCards }}">
      <h3 class="sh-cpanel__nojs-title">Đang học</h3>
      @if($learning->isEmpty())
        <div class="sh-empty">
          <span class="sh-empty__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v15H6.5A2.5 2.5 0 0 0 4 20.5v-15Z"/><path d="M4 20.5A2.5 2.5 0 0 0 6.5 23H20"/></svg>
          </span>
          <p class="sh-empty__text">Bạn chưa có khóa học nào. Hãy khám phá khóa học phù hợp với mình.</p>
          <a href="{{ route('student.courses') }}" class="sh-btn sh-btn--primary">Khám phá khóa học</a>
        </div>
      @else
        <div class="sh-cgrid" id="my-courses-grid">
          @foreach($learning as $i => $e)
            @php
              $course = $e->course;
              $tUser = $course->teacher?->user;
              $progress = $e->progress;
              $percent = $progress['total'] ? (int) round($progress['completed'] / $progress['total'] * 100) : 0;
              $tone = $subjectTheme[$course->subject] ?? $themeCycle[$i % 3];
              $lessonLabel = null; $lessonText = null;
              if ($e->next_session) {
                $lessonLabel = 'Bài học tiếp theo';
                $lessonText = 'Buổi '.$e->next_session->session_no.($e->next_session->title ? ': '.$e->next_session->title : '').' · '.$e->next_session->scheduled_at->format('H:i d/m');
              } elseif ($e->last_session) {
                $lessonLabel = 'Bài học gần nhất';
                $lessonText = 'Buổi '.$e->last_session->session_no.($e->last_session->title ? ': '.$e->last_session->title : '');
              }
            @endphp
            <article class="sh-cc sh-cc--{{ $tone }}{{ $i >= $initialCards ? ' is-extra' : '' }}" data-reveal="fade-up" data-reveal-delay="{{ ($i % 4) * 90 }}">
              <div class="sh-cc__banner">
                @if($course->thumbnail_url)
                  <img src="{{ $course->thumbnail_url }}" alt="" loading="lazy" onerror="this.remove()">
                @endif
                @include('partials.subject-art', ['subject' => $course->subject])
                <span class="sh-pill sh-pill--success sh-cc__status">Đang học</span>
              </div>
              <div class="sh-cc__body">
                <span class="sh-cc__tag">Khóa học</span>
                <h3 class="sh-cc__title"><a class="sh-cc__link" href="{{ route('student.courses.show', $e->id) }}">{{ $course->subject }}</a></h3>
                <p class="sh-cc__tutor">
                  <img class="avatar avatar--sm" src="{{ $tUser?->avatar_url ?: 'https://i.pravatar.cc/64?u='.($course->teacher?->id ?? $course->id) }}" alt="" loading="lazy">
                  <span>{{ $tUser?->full_name ?: 'Gia sư' }}</span>
                </p>
                <div class="sh-course__progress">
                  <p class="sh-course__progress-label">
                    <span>Đã học {{ $progress['completed'] }}/{{ $progress['total'] }} buổi live</span>
                    <strong>{{ $percent }}%</strong>
                  </p>
                  <div class="sh-progress" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100" aria-label="Tiến độ khóa {{ $course->subject }}">
                    <div class="sh-progress__fill" style="--w:{{ $percent }}%"></div>
                  </div>
                </div>
                @if($lessonText)
                  <p class="sh-course__lesson"><span>{{ $lessonLabel }}</span>{{ $lessonText }}</p>
                @endif
                <p class="sh-cc__next">{{ (int) ($course->materials_count ?? 0) }} tài liệu · <a href="{{ route('student.schedule') }}">Xem thời khóa biểu</a></p>
              </div>
              <div class="sh-cc__foot">
                <span class="sh-btn sh-btn--sm sh-btn--primary sh-btn--block" aria-hidden="true">
                  <svg viewBox="0 0 24 24" width="14" height="14" fill="currentColor"><path d="M8 5.5v13l11-6.5-11-6.5Z"/></svg>
                  Tiếp tục học
                </span>
              </div>
            </article>
          @endforeach
        </div>
      @endif
    </div>
  </section>

  {{-- Thành tích: giữ nguyên khu vực hiện có (yêu cầu không liệt kê xóa) --}}
  <section class="sh-section" aria-labelledby="achievements-heading">
    <div class="sh-section__head" data-reveal="fade-up">
      <div>
        <h2 class="sh-section__title" id="achievements-heading">Thành tích của bạn</h2>
        <p class="sh-section__subtitle">Gửi yêu cầu vinh danh để Admin xét duyệt.</p>
      </div>
      <a href="{{ route('achievements') }}" class="sh-link">Gửi yêu cầu vinh danh →</a>
    </div>

    <div class="grid grid--4 sh-achievements" id="achievements-grid">
      @php $achLabel = ['approved' => 'Đã duyệt', 'pending' => 'Đang chờ duyệt', 'rejected' => 'Bị từ chối']; @endphp
      @forelse($achievements->take(4) as $a)
        <article class="card achievement-card" data-reveal="fade-up" data-reveal-delay="{{ $loop->index * 90 }}">
          <div class="achievement-card__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/></svg>
          </div>
          <h3 class="achievement-card__title">{{ $a->level }}</h3>
          <p class="achievement-card__desc">{{ $achLabel[$a->status] ?? $a->status }}</p>
        </article>
      @empty
        <p class="text-secondary text-sm">Bạn chưa gửi thành tích nào. <a href="{{ route('achievements') }}">Gửi ngay →</a></p>
      @endforelse
    </div>
  </section>

  {{-- ============ KHU VỰC 6: THÔNG BÁO MỚI NHẤT (ngay trước footer) ============ --}}
  <section class="sh-section sh-section--last" aria-labelledby="notif-heading" id="student-notifications">
    <div class="sh-section__head" data-reveal="fade-up">
      <div>
        <h2 class="sh-section__title" id="notif-heading">Thông báo mới nhất</h2>
        <p class="sh-section__subtitle">
          @if($unreadNotificationsCount > 0)
            Bạn có <strong id="sh-unread-count">{{ $unreadNotificationsCount }}</strong> thông báo chưa đọc.
          @else
            Bạn đã xem hết thông báo.
          @endif
        </p>
      </div>
      <div class="sh-section__actions">
        @if($notifications->isNotEmpty())
          <button type="button" class="sh-link sh-link--btn" data-sh-mark-all @if($unreadNotificationsCount === 0) hidden @endif>Đánh dấu tất cả đã đọc</button>
        @endif
        <button type="button" class="sh-link sh-link--btn" data-sh-open-bell>Xem tất cả thông báo →</button>
      </div>
    </div>

    @if($notifications->isEmpty())
      <div class="sh-empty" data-reveal="fade-up">
        <span class="sh-empty__icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 1 1 12 0c0 4 1.5 5.5 2 6.5H4c.5-1 2-2.5 2-6.5Z"/><path d="M9.5 18a2.5 2.5 0 0 0 5 0"/></svg>
        </span>
        <p class="sh-empty__text">Bạn chưa có thông báo nào.</p>
      </div>
    @else
      <ul class="sh-notifs" id="sh-notif-list" data-reveal="fade-up">
        @foreach($notifications as $n)
          @php
            [$nTone, $nIcon] = $notifIcons[\Illuminate\Support\Str::after($n->type, '.')] ?? $notifDefaultIcon;
            $isUnread = $n->read_at === null;
          @endphp
          <li class="sh-notif{{ $isUnread ? ' is-unread' : '' }}" data-sh-notif data-id="{{ $n->id }}" data-unread="{{ $isUnread ? 1 : 0 }}">
            @if($n->link_url)
              <a class="sh-notif__main" href="{{ $n->link_url }}" data-sh-notif-link>
            @else
              <div class="sh-notif__main">
            @endif
              <span class="sh-notif__icon sh-notif__icon--{{ $nTone }}" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">{!! $nIcon !!}</svg>
              </span>
              <span class="sh-notif__content">
                <span class="sh-notif__title">{{ $n->title }}</span>
                @if($n->body)<span class="sh-notif__body">{{ $n->body }}</span>@endif
                <time class="sh-notif__time" datetime="{{ $n->created_at->toIso8601String() }}" title="{{ $n->created_at->format('d/m/Y H:i') }}">{{ $n->created_at->locale('vi')->diffForHumans() }}</time>
              </span>
              <span class="sh-notif__state">{{ $isUnread ? 'Chưa đọc' : 'Đã đọc' }}</span>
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
@include('partials.tutor-profile-panel', ['canEnroll' => true, 'isGuest' => false])
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/tutors-scholar.css') }}?v={{ filemtime(public_path('css/tutors-scholar.css')) }}">
<link rel="stylesheet" href="{{ asset('css/student-home.css') }}?v={{ filemtime(public_path('css/student-home.css')) }}">
@endpush

@push('scripts')
<script src="{{ asset('js/student-home.js') }}"></script>
@endpush