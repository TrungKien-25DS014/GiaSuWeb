@extends('layouts.app')
@section('title', $course->subject.' | GiaSuKetNoi — Gia sư')
@section('main-class', 'main-content teacher-course-detail-main')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="{{ asset('css/teacher-course-detail.css') }}?v={{ filemtime(public_path('css/teacher-course-detail.css')) }}">
@endpush

@section('content')
@php
  $pendingCount = $pending->count();
  $activeStudentCount = $active->where('status', 'active')->count();
  $seatTaken = $pendingCount + $activeStudentCount;
  $capacityFull = $course->max_students !== null && $seatTaken >= $course->max_students;
  $completedCount = $course->sessions->where('status', 'completed')->count();
  $nextSession = $course->sessions->first(fn ($session) => $session->status === 'scheduled' && $session->displayStatus() === 'upcoming');
  $reviewState = $course->reviewState();
  $statusClass = match ($reviewState) {
    'pending_approval' => 'course-detail__pill--pending',
    'rejected', 'closed' => 'course-detail__pill--muted',
    default => '',
  };
  $maxStudentsLabel = $course->max_students === null ? 'Không giới hạn' : $course->max_students;
  $completedSessionsTotal = $course->num_live_sessions;
  $lastSession = $course->sessions->last();
  $defaultNewSessionAt = ($lastSession && $lastSession->scheduled_at->isFuture()
    ? $lastSession->scheduled_at->copy()
    : now())->addWeek()->format('Y-m-d\TH:i');
  $createSessionHasErrors = $errors->has('scheduled_at') || $errors->has('title');
@endphp
<div
  class="teacher-course-detail"
  id="teacher-course-detail"
  data-course-id="{{ $course->id }}"
  data-seat-taken="{{ $seatTaken }}"
  data-max-students="{{ $course->max_students ?? '' }}"
  data-active-students="{{ $activeStudentCount }}"
  data-active-total="{{ $active->count() }}"
  data-pending-students="{{ $pendingCount }}"
  data-completed-sessions="{{ $completedCount }}"
>
  @include('components.flash')

  <a href="{{ route('teacher.courses.index') }}" class="course-detail__back">← Khóa dạy của bạn</a>

  <header class="course-detail__head">
    <h1 class="course-detail__title">{{ $course->subject }}</h1>
    <span class="course-detail__pill {{ $statusClass }}">{{ $course->reviewBadge()[1] }}</span>
  </header>

  @if($reviewState === 'pending_approval')
    <div class="course-detail__notice" role="status">
      Khóa học đang chờ Admin duyệt{{ $course->submitted_at ? ' (gửi lúc '.$course->submitted_at->format('d/m/Y H:i').')' : '' }}. Bạn chưa thể chỉnh sửa cho tới khi có kết quả.
    </div>
  @elseif($reviewState === 'rejected')
    <div class="course-detail__notice" role="alert">
      <strong>Khóa học bị từ chối{{ $course->reviewed_at ? ' lúc '.$course->reviewed_at->format('d/m/Y H:i') : '' }}.</strong>
      <span>Lý do: {{ $course->rejection_reason ?: 'Không có ghi chú.' }}</span>
      <span>Hãy chỉnh sửa theo góp ý rồi gửi duyệt lại.</span>
      <button type="button" class="course-detail__button course-detail__button--edit" data-submit-course="{{ $course->id }}">Gửi duyệt lại</button>
    </div>
  @endif

  <div class="course-detail__meta" aria-label="Thống kê khóa học">
    <span class="course-detail__meta-chip">
      <strong><span data-active-count>{{ $activeStudentCount }}</span> / {{ $maxStudentsLabel }}</strong>
      học viên đang học
    </span>
    <span class="course-detail__meta-chip">
      <strong><span data-completed-count>{{ $completedCount }}</span> / {{ $completedSessionsTotal }}</strong>
      buổi đã live
    </span>
  </div>

  <section class="course-detail__hero" aria-label="Buổi live tiếp theo" data-next-hero>
    <span class="course-detail__hero-orb" aria-hidden="true"></span>
    @if($nextSession)
      @php
        $secondsUntilNext = $nextSession->scheduled_at->timestamp - now()->timestamp;
        $initialCountdown = $secondsUntilNext <= 0
          ? 'đang diễn ra'
          : ($secondsUntilNext < 86400
            ? 'còn '.max(1, (int) ceil($secondsUntilNext / 3600)).' giờ'
            : 'còn '.(int) floor($secondsUntilNext / 86400).' ngày');
      @endphp
      <div class="course-detail__hero-content" data-hero-content>
        <span class="course-detail__hero-label" data-hero-label>Buổi live tiếp theo · {{ $initialCountdown }}</span>
        <strong class="course-detail__hero-title">
          <span data-hero-name>Buổi {{ $nextSession->session_no }}{{ $nextSession->title ? ' · '.$nextSession->title : '' }}</span>
          · <span data-hero-time>{{ $nextSession->scheduled_at->format('H:i') }}</span>
          · <span data-hero-day>{{ $nextSession->scheduled_at->locale('vi')->translatedFormat('l, d/m/Y') }}</span>
        </strong>
      </div>
      <div class="course-detail__hero-action" data-hero-action>
        <button
          type="button"
          class="course-detail__button course-detail__button--hero-disabled"
          data-live-btn
          data-hero-live
          data-session-id="{{ $nextSession->id }}"
          data-session-status="{{ $nextSession->status }}"
          data-scheduled-at="{{ $nextSession->scheduled_at->toIso8601String() }}"
          data-live-open="0"
          disabled
        >Đang cập nhật trạng thái…</button>
      </div>
    @else
      <div class="course-detail__hero-content" data-hero-empty>
        <span class="course-detail__hero-label">Buổi live tiếp theo</span>
        <strong class="course-detail__hero-title course-detail__hero-empty">Chưa có buổi nào sắp tới</strong>
      </div>
      <div class="course-detail__hero-action" data-hero-action hidden></div>
    @endif
  </section>

  <div class="course-detail__tabs" role="tablist" aria-label="Nội dung khóa học">
    <button
      type="button"
      class="course-detail__tab"
      id="course-tab-students"
      role="tab"
      aria-selected="true"
      aria-controls="course-panel-students"
      tabindex="0"
      data-course-tab="students"
    >
      Học viên
      @if($pendingCount > 0)
        <span class="course-detail__tab-badge" data-pending-badge>{{ $pendingCount }} chờ</span>
      @else
        <span class="course-detail__tab-badge" data-pending-badge hidden>0 chờ</span>
      @endif
    </button>
    <button
      type="button"
      class="course-detail__tab"
      id="course-tab-sessions"
      role="tab"
      aria-selected="false"
      aria-controls="course-panel-sessions"
      tabindex="-1"
      data-course-tab="sessions"
    >Buổi live</button>
  </div>

  <section
    class="course-detail__panel"
    id="course-panel-students"
    role="tabpanel"
    aria-labelledby="course-tab-students"
    data-course-panel="students"
  >
    <h2 class="course-detail__section-title">
      Chờ xác nhận (<span data-pending-count>{{ $pendingCount }}</span>)
    </h2>
    <div class="course-detail__list" id="pending-list">
      @forelse($pending as $e)
        @php
          $studentName = $e->student->full_name ?: 'Học sinh';
          $studentInitial = mb_strtoupper(mb_substr($studentName, 0, 1));
        @endphp
        <article class="course-detail__row" data-enrollment-row="{{ $e->id }}">
          <span class="course-detail__avatar" aria-hidden="true">
            <span>{{ $studentInitial }}</span>
            @if($e->student->avatar_url)
              <img src="{{ $e->student->avatar_url }}" alt="" loading="lazy" onerror="this.remove()">
            @endif
          </span>
          <div class="course-detail__person">
            <strong data-student-name>{{ $studentName }}</strong>
            <span>{{ $e->student->email }}</span>
          </div>
          <div class="course-detail__actions">
            <button type="button" class="course-detail__button course-detail__button--reject" data-reject-enrollment="{{ $e->id }}">Từ chối</button>
            <button
              type="button"
              class="course-detail__button course-detail__button--confirm"
              data-confirm-enrollment="{{ $e->id }}"
              @if($capacityFull) disabled @endif
            >Xác nhận</button>
          </div>
        </article>
      @empty
      @endforelse
      <div class="course-detail__empty" data-pending-empty @if($pendingCount > 0) hidden @endif>Không có học viên nào đang chờ.</div>
      <div class="course-detail__note" data-capacity-note @if(! $capacityFull) hidden @endif>
        Lớp đã đủ {{ $course->max_students }} học viên. Hãy tăng sĩ số hoặc từ chối đơn để tiếp tục.
      </div>
    </div>

    <h2 class="course-detail__section-title">
      Đang học / Đã hoàn tất (<span data-active-section-count>{{ $active->count() }}</span>)
    </h2>
    <div class="course-detail__list" id="active-list">
      @foreach($active as $e)
        @php
          $studentName = $e->student->full_name ?: 'Học sinh';
          $studentInitial = mb_strtoupper(mb_substr($studentName, 0, 1));
        @endphp
        <article class="course-detail__row" data-active-enrollment-row>
          <span class="course-detail__avatar" aria-hidden="true">
            <span>{{ $studentInitial }}</span>
            @if($e->student->avatar_url)
              <img src="{{ $e->student->avatar_url }}" alt="" loading="lazy" onerror="this.remove()">
            @endif
          </span>
          <div class="course-detail__person">
            <strong>{{ $studentName }}</strong>
            <span>{{ $e->student->email }}</span>
          </div>
          <span class="course-detail__pill" data-enrollment-status="{{ $e->status }}">
            {{ $e->status === 'completed' ? 'Hoàn tất' : 'Đang học' }}
          </span>
        </article>
      @endforeach
      <div class="course-detail__empty" data-active-empty @if($active->isNotEmpty()) hidden @endif>Chưa có học viên nào đang học hoặc đã hoàn tất.</div>
    </div>
  </section>

  <section
    class="course-detail__panel"
    id="course-panel-sessions"
    role="tabpanel"
    aria-labelledby="course-tab-sessions"
    data-course-panel="sessions"
    hidden
  >
    <details class="course-detail__create-session-toggle" @if($createSessionHasErrors) open @endif>
      <summary class="course-detail__sessions-toolbar" aria-controls="create-session-form">
        <h2 class="course-detail__section-title">Các buổi live</h2>
        <span class="course-detail__button course-detail__button--edit">+ Tạo buổi live</span>
      </summary>
      <form
        class="course-detail__create-session-form"
        id="create-session-form"
        action="{{ route('teacher.courses.sessions.store', ['course' => $course->id]) }}"
        method="POST"
      >
        @csrf
        <label>
          <span>Ngày và giờ <span aria-hidden="true">*</span></span>
          <input type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at', $defaultNewSessionAt) }}" required>
        </label>
        <label>
          <span>Tên buổi <span class="text-secondary">(không bắt buộc)</span></span>
          <input type="text" name="title" value="{{ old('title') }}" maxlength="255" placeholder="Ví dụ: Ôn tập chương 2">
        </label>
        <p class="course-detail__create-session-hint">Mặc định là 7 ngày sau buổi cuối; bạn có thể đổi ngày giờ trước khi tạo.</p>
        @if($createSessionHasErrors)
          <p class="course-detail__create-session-error" role="alert">
            {{ $errors->first('scheduled_at') ?: $errors->first('title') }}
          </p>
        @endif
        <div class="course-detail__create-session-actions">
          <button type="submit" class="course-detail__button course-detail__button--live">Tạo lịch</button>
        </div>
      </form>
    </details>
    <div class="course-detail__list" id="session-list">
      @forelse($course->sessions as $s)
        @php
          $displayStatus = $s->displayStatus();
          $statusLabel = match ($displayStatus) {
            'live' => 'Đang live',
            'completed' => 'Đã live',
            'missed' => 'Đã bỏ lỡ',
            'cancelled' => 'Đã hủy',
            default => 'Sắp tới',
          };
          $statusTone = match ($displayStatus) {
            'live' => 'course-detail__session-status--live',
            'completed' => 'course-detail__session-status--done',
            'missed', 'cancelled' => 'course-detail__session-status--muted',
            default => '',
          };
          $numberTone = in_array($displayStatus, ['live', 'completed'], true)
            ? 'course-detail__session-number--done'
            : (in_array($displayStatus, ['missed', 'cancelled'], true) ? 'course-detail__session-number--muted' : '');
          $studentSessionTitle = 'Buổi '.$s->session_no.($s->title ? ' · '.$s->title : '');
        @endphp
        <article
          class="course-detail__row"
          data-session-row
          data-session-id="{{ $s->id }}"
          data-status="{{ $s->status }}"
          data-display-status="{{ $displayStatus }}"
          data-live-open="{{ $displayStatus === 'live' ? '1' : '0' }}"
          data-scheduled-at="{{ $s->scheduled_at->toIso8601String() }}"
          data-title="{{ $s->title }}"
          data-session-name="{{ $studentSessionTitle }}"
          data-live-url="{{ route('teacher.courses.sessions.live', ['course' => $course->id, 'session' => $s->id]) }}"
        >
          <span class="course-detail__session-number {{ $numberTone }}" aria-label="Buổi {{ $s->session_no }}">{{ $s->session_no }}</span>
          <div class="course-detail__session-info">
            <div class="course-detail__session-name">
              <strong>Buổi {{ $s->session_no }}</strong>
              <span data-session-title-area>@if($s->title)<span data-session-title-text>{{ $s->title }}</span>@endif</span>
              <span class="course-detail__session-status {{ $statusTone }}" data-session-status-label>{{ $statusLabel }}</span>
            </div>
            <div class="course-detail__session-time" data-session-time>
              {{ $s->scheduled_at->format('H:i') }} · {{ $s->scheduled_at->locale('vi')->translatedFormat('l, d/m/Y') }}
            </div>
          </div>
          <div class="course-detail__actions">
            @if($s->status === 'scheduled')
              <button
                type="button"
                class="course-detail__button course-detail__button--edit"
                data-edit-session="{{ $s->id }}"
              >Sửa tên phiên</button>
              <button
                type="button"
                class="course-detail__button course-detail__button--hero-disabled"
                data-live-btn
                data-session-id="{{ $s->id }}"
                data-session-status="{{ $s->status }}"
                data-scheduled-at="{{ $s->scheduled_at->toIso8601String() }}"
                data-live-open="{{ $displayStatus === 'live' ? '1' : '0' }}"
                disabled
              >Đang cập nhật trạng thái…</button>
            @endif
            @if($s->liveSession?->recording_url)
              <a href="#" class="course-detail__button course-detail__button--edit course-detail__recording" data-view-recording="{{ $s->id }}">Xem lại</a>
            @endif
          </div>
        </article>
      @empty
        <div class="course-detail__empty">Chưa có buổi live nào trong khóa học.</div>
      @endforelse
    </div>
  </section>
</div>
@endsection

@push('scripts')
<script>
  window.GS_LIVE_CONFIG = {
    openBeforeMinutes: {{ (int) config('giasu.live.open_before_minutes') }},
    missedBufferMinutes: {{ (int) config('giasu.live.missed_buffer_minutes') }}
  };
</script>
<script src="{{ asset('js/teacher-course-detail.js') }}?v={{ filemtime(public_path('js/teacher-course-detail.js')) }}"></script>
@endpush
