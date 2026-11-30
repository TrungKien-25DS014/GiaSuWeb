@php
  $statusBadge = $course->reviewBadge();
  $reviewState = $course->reviewState();
  $statusClass = match ($reviewState) {
    'published' => 'is-open',
    'pending_approval' => 'is-pending',
    'closed' => 'is-closed',
    'rejected' => 'is-rejected',
    default => '',
  };
  $activeStudents = (int) $course->active_count;
  $capacity = $course->max_students;
  $sessionTotal = (int) $course->num_live_sessions;
  $completedSessions = min($sessionTotal, (int) $course->completed_sessions);
  $filledSegments = $sessionTotal > 0 ? (int) ceil($completedSessions / $sessionTotal * 3) : 0;
  $seatIndicators = $capacity === null ? 3 : min(3, max(1, (int) $capacity));
@endphp
<article class="teacher-course-card">
  <div class="teacher-course-card__head">
    <span class="teacher-course-card__eyebrow">Lớp của tôi</span>
    <span class="teacher-course-card__status {{ $statusClass }}">{{ $statusBadge[1] }}</span>
  </div>

  <h3 class="teacher-course-card__title">
    <a class="teacher-course-card__link" href="{{ route('teacher.courses.show', $course) }}">{{ $course->subject }}</a>
  </h3>

  <div class="teacher-course-card__divider" aria-hidden="true"></div>

  <div class="teacher-course-card__metrics">
    <div class="teacher-course-card__metric">
      <strong>{{ $activeStudents }}/{{ $capacity === null ? '∞' : $capacity }}</strong>
      <span>học viên đang học</span>
      <span class="teacher-course-card__dots" aria-hidden="true">
        @for($dot = 0; $dot < $seatIndicators; $dot++)
          <i class="{{ $dot < $activeStudents ? 'is-filled' : '' }}"></i>
        @endfor
      </span>
      @if($course->pending_count > 0)
        <small>{{ $course->pending_count }} chờ xác nhận</small>
      @endif
    </div>

    <div class="teacher-course-card__metric teacher-course-card__metric--sessions">
      <strong>{{ $completedSessions }}/{{ $sessionTotal }}</strong>
      <span>buổi đã live</span>
      <span class="teacher-course-card__segments" aria-hidden="true">
        @for($segment = 0; $segment < 3; $segment++)
          <i class="{{ $segment < $filledSegments ? 'is-filled' : '' }}"></i>
        @endfor
      </span>
    </div>
  </div>

  <a class="teacher-course-card__action" href="{{ route('teacher.courses.show', $course) }}">
    Quản lý lớp
    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
  </a>
</article>
