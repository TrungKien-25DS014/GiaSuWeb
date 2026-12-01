@php
  $showPendingActions = $showPendingActions ?? true;
  $reviewState = $course->reviewState();
  [$statusClass, $statusLabel] = match ($reviewState) {
    'published' => ['is-open', 'Đang mở'],
    'pending_approval' => ['is-pending', 'Chờ duyệt'],
    'closed' => ['is-closed', 'Đã đóng'],
    default => ['', $course->reviewBadge()[1]],
  };
  $capacity = $course->max_students;
  $activeCount = (int) $course->active_count;
  $activeEnrollments = $course->enrollments->where('status', 'active')->sortBy('created_at');
  $pendingEnrollments = $course->enrollments->where('status', 'pending_confirmation');
  $visibleActive = $activeEnrollments->take(5);
  $visibleSlots = $capacity === null ? 0 : min(5, max(0, (int) $capacity - $activeCount - $pendingEnrollments->count()));
  $sessionTotal = (int) $course->num_live_sessions;
  $completedSessions = min($sessionTotal, (int) $course->completed_sessions);
  $progress = $sessionTotal > 0 ? (int) round($completedSessions / $sessionTotal * 100) : 0;
  $nextSession = $course->sessions->first();
  $initialsOfStudent = fn ($name) => collect(explode(' ', trim($name ?: 'Học viên')))
    ->filter()
    ->take(2)
    ->map(fn ($part) => mb_substr($part, 0, 1))
    ->implode('');
@endphp
<article class="tc-course-card" data-course-card data-course-state="{{ $reviewState }}"
         data-course-name="{{ \Illuminate\Support\Str::lower($course->subject) }}"
         data-course-pending-count="{{ $pendingEnrollments->count() }}"
         data-course-capacity="{{ $capacity ?? '' }}">
  <header class="tc-course-card__head">
    <span class="tc-course-card__eyebrow">Lớp của tôi</span>
    <span class="tc-course-card__status {{ $statusClass }}">{{ $statusLabel }}</span>
  </header>

  <div class="tc-course-card__identity">
    <h2 class="tc-course-card__title">{{ $course->subject }}</h2>
    <p class="tc-course-card__subtitle">{{ $sessionTotal }} buổi livestream · Tối đa {{ $capacity ?? 'không giới hạn' }} học viên</p>
  </div>

  <div class="tc-course-card__stats">
    <section class="tc-course-card__stat" aria-label="Số học viên đang học">
      <strong><span data-active-count>{{ $activeCount }}</span><small>/{{ $capacity ?? '∞' }}</small></strong>
      <p>Học viên đang học</p>
      <div class="tc-course-card__avatars" data-active-avatars aria-label="{{ $activeCount }} học viên đang học">
        @foreach($visibleActive as $enrollment)
          @php $student = $enrollment->student; @endphp
          @if($student?->avatar_url)
            <img class="tc-course-card__avatar" src="{{ $student->avatar_url }}" alt="" title="{{ $student->full_name }}" loading="lazy" data-active-avatar>
          @else
            <span class="tc-course-card__avatar tc-course-card__avatar--initials" title="{{ $student?->full_name ?: 'Học viên' }}" data-active-avatar>{{ $initialsOfStudent($student?->full_name) }}</span>
          @endif
        @endforeach
        @if($activeCount > $visibleActive->count())
          <span class="tc-course-card__avatar tc-course-card__avatar--more" data-active-overflow>+{{ $activeCount - $visibleActive->count() }}</span>
        @endif
        @for($slot = 0; $slot < $visibleSlots; $slot++)
          <span class="tc-course-card__avatar tc-course-card__avatar--slot" data-seat-slot aria-hidden="true">+</span>
        @endfor
      </div>
    </section>

    <section class="tc-course-card__stat tc-course-card__stat--sessions" aria-label="Tiến độ buổi livestream">
      <strong>{{ $completedSessions }}<small>/{{ $sessionTotal }}</small></strong>
      <p>Buổi đã livestream</p>
      <div class="tc-course-card__progress" role="progressbar" aria-label="Tiến độ buổi học" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress }}">
        <span style="width: {{ $progress }}%"></span>
      </div>
    </section>
  </div>

  @if($nextSession)
    <p class="tc-course-card__next">Buổi tiếp theo: <strong>{{ $nextSession->scheduled_at->locale('vi')->translatedFormat('D, d/m') }} · {{ $nextSession->scheduled_at->format('H:i') }}</strong></p>
  @else
    <p class="tc-course-card__next">Chưa có buổi học sắp tới</p>
  @endif

  @if($pendingEnrollments->isNotEmpty() && $showPendingActions)
    <button class="tc-course-card__pending" type="button" data-toggle-course-pending aria-expanded="false" aria-controls="course-pending-{{ $course->id }}">
      <span><strong data-course-pending-count>{{ $pendingEnrollments->count() }}</strong> đơn chờ xác nhận</span>
      <span class="tc-course-card__pending-action">Xem <span aria-hidden="true">⌄</span></span>
    </button>
    <ul class="tc-course-card__pending-list" id="course-pending-{{ $course->id }}" data-course-pending-list hidden>
      @foreach($pendingEnrollments as $enrollment)
        @php $student = $enrollment->student; @endphp
        <li class="tc-pending-row" data-course-pending-order data-enrollment-id="{{ $enrollment->id }}"
            data-student-name="{{ $student?->full_name ?: 'Học viên' }}" data-student-avatar="{{ $student?->avatar_url }}">
          @if($student?->avatar_url)
            <img class="tc-course-card__avatar" src="{{ $student->avatar_url }}" alt="" loading="lazy">
          @else
            <span class="tc-course-card__avatar tc-course-card__avatar--initials" aria-hidden="true">{{ $initialsOfStudent($student?->full_name) }}</span>
          @endif
          <span class="tc-pending-row__student">
            <strong>{{ $student?->full_name ?: 'Học viên' }}</strong>
            <small>Đăng ký {{ $enrollment->created_at->locale('vi')->diffForHumans() }}</small>
          </span>
          <button type="button" class="tc-pending-row__button" data-course-enrollment-action="reject" data-enrollment-id="{{ $enrollment->id }}">Từ chối</button>
          <button type="button" class="tc-pending-row__button tc-pending-row__button--confirm" data-course-enrollment-action="confirm" data-enrollment-id="{{ $enrollment->id }}">Xác nhận</button>
        </li>
      @endforeach
    </ul>
  @elseif($pendingEnrollments->isNotEmpty())
    <a class="tc-course-card__pending tc-course-card__pending--static" href="{{ route('teacher.enrollments.pending') }}">
      <span><strong>{{ $pendingEnrollments->count() }}</strong> đơn chờ xác nhận</span>
      <span class="tc-course-card__pending-action">Xem tất cả <span aria-hidden="true">→</span></span>
    </a>
  @endif

  <a class="tc-course-card__manage" href="{{ route('teacher.courses.show', $course) }}">
    Quản lý lớp
    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
  </a>
</article>
