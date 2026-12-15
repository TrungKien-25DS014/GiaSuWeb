@php
  $teacherName = $teacherUser?->full_name ?: 'Gia sư';
  $nameParts = preg_split('/\s+/u', trim($teacherName), -1, PREG_SPLIT_NO_EMPTY);
  $teacherInitials = mb_strtoupper(mb_substr($nameParts[0] ?? 'G', 0, 1).(count($nameParts) > 1 ? mb_substr(end($nameParts), 0, 1) : ''));
@endphp
<article class="{{ $cardClass }}" data-card-design="reference" data-reveal="fade-up" data-reveal-delay="{{ $revealDelay ?? 0 }}">
  <div class="course-reference-card__top">
    <span class="course-reference-card__eyebrow">Khóa học</span>
    @if($rating > 0)
      <span class="course-reference-card__rating" aria-label="{{ number_format($rating, 0, ',', '.') }} sao tích lũy">
        <span aria-hidden="true">★</span> {{ number_format($rating, 0, ',', '.') }} sao
      </span>
    @endif
  </div>

  <h3 class="course-reference-card__title">
    <a class="course-reference-card__link" href="{{ $linkHref }}">{{ $course->subject }}</a>
  </h3>

  <div class="course-reference-card__teacher">
    @if($teacherUser?->avatar_url)
      <img class="course-reference-card__avatar" src="{{ $teacherUser->avatar_url }}" alt="" loading="lazy"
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

  <div class="course-reference-card__metrics">
    <div class="course-reference-card__metric">
      <strong>{{ $course->num_live_sessions }}</strong>
      <span>buổi học</span>
    </div>
    <div class="course-reference-card__metric">
      <strong>{{ $seatsLeft === null ? '∞' : $seatsLeft }}</strong>
      <span>chỗ còn lại</span>
    </div>
  </div>

  @if($actionType === 'link')
    <a class="course-reference-card__action" href="{{ $actionHref }}">
      {{ $actionText }}
      <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
    </a>
  @else
    <button type="button" class="course-reference-card__action" data-enroll-course="{{ $course->id }}" @disabled($actionDisabled ?? false)>
      {{ ($actionDisabled ?? false) ? 'Hết chỗ' : $actionText }}
      @unless($actionDisabled ?? false)
        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
      @endunless
    </button>
  @endif
</article>
