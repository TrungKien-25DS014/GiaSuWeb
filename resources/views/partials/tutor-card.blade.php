@php
  $teacher = $course->teacher;
  $tUser = $teacher?->user;
  $isOnline = in_array($teacher?->id, $onlineTeacherIds ?? [], true);
  $isLive = in_array($teacher?->id, $liveTeacherIds ?? [], true);
  $rating = (float) ($teacher?->rating_avg_month ?? 0);
@endphp
<article class="card tutor-card">
  <div class="card__body">
    <div class="tutor-card__top">
      <img class="avatar avatar--md" src="{{ $tUser?->avatar_url ?: 'https://i.pravatar.cc/96?u='.$teacher?->id }}" alt="Ảnh đại diện gia sư {{ $tUser?->full_name }}">
      <div>
        <h3 class="tutor-card__name">{{ $tUser?->full_name ?: 'Gia sư' }}</h3>
        <p class="tutor-card__subject">{{ $course->subject }}</p>
      </div>
    </div>
    <div class="tutor-card__meta">
      <span class="rating" aria-label="{{ $rating }} trên 5 sao">
        @for($i = 1; $i <= 5; $i++)<span class="rating__star{{ $i <= round($rating) ? ' rating__star--filled' : '' }}">★</span>@endfor
        <span class="rating__count">{{ $rating > 0 ? number_format($rating, 1) : 'Chưa có đánh giá' }}</span>
      </span>
      @if($isLive)
        <span class="badge badge--info"><span class="status-dot status-dot--live" aria-hidden="true"></span>Đang livestream</span>
      @elseif($isOnline)
        <span class="badge badge--success"><span class="status-dot status-dot--live" aria-hidden="true"></span>Đang online</span>
      @else
        <span class="badge badge--warning">Ngoại tuyến</span>
      @endif
    </div>
  </div>
  <div class="card__footer">
    <span class="meta-label">{{ $course->num_live_sessions }} buổi livestream</span>
    @if(($mode ?? 'guest') === 'student')
      <a href="{{ route('student.dashboard', ['teacher_id' => $teacher->id]) }}#teacher-map" class="btn btn--secondary btn--sm">Xem khóa học</a>
    @elseif(($mode ?? 'guest') === 'anchor')
      <a href="{{ route('home', ['teacher_id' => $teacher->id]) }}#teacher-map" class="btn btn--secondary btn--sm">Xem khóa học</a>
    @else
      <a href="{{ route('login') }}" class="btn btn--secondary btn--sm" data-auth-modal="login">Đăng nhập để xem</a>
    @endif
  </div>
</article>
