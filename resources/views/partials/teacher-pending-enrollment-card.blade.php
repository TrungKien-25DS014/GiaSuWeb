@php
  $student = $enrollment->student;
  $course = $enrollment->course;
  $nextSession = $course?->sessions->first();
  $initials = \Illuminate\Support\Str::of($student?->full_name ?? 'Học viên')
    ->explode(' ')
    ->filter()
    ->map(fn ($part) => mb_substr($part, 0, 1))
    ->take(2)
    ->implode('');
@endphp
<li class="th-order" data-pending-order data-enrollment-id="{{ $enrollment->id }}">
  <article class="th-order__card">
    <header class="th-order__head">
      @if($student?->avatar_url)
        <img class="th-stu__avatar" src="{{ $student->avatar_url }}" alt="" loading="lazy" width="44" height="44">
      @else
        <span class="th-stu__avatar th-stu__avatar--initials" aria-hidden="true">{{ $initials }}</span>
      @endif
      <div class="th-order__student">
        <h3 class="th-order__name">{{ $student?->full_name ?: 'Học viên' }}</h3>
        <span class="th-pill th-pill--warning">Chờ xác nhận</span>
      </div>
    </header>

    <dl class="th-order__details">
      <div>
        <dt>Môn / lớp</dt>
        <dd>{{ $course?->subject ?: 'Chưa có thông tin' }}</dd>
      </div>
      <div>
        <dt>Lịch đề xuất</dt>
        <dd>
          @if($nextSession)
            Buổi {{ $nextSession->session_no }} · {{ $nextSession->scheduled_at->locale('vi')->translatedFormat('l, d/m/Y') }} lúc {{ $nextSession->scheduled_at->format('H:i') }}
          @else
            Chưa có lịch đề xuất
          @endif
        </dd>
      </div>
      <div>
        <dt>Thời gian đăng ký</dt>
        <dd><time datetime="{{ $enrollment->created_at->toIso8601String() }}">{{ $enrollment->created_at->format('H:i · d/m/Y') }}</time></dd>
      </div>
    </dl>

    <footer class="th-order__actions">
      <button type="button" class="th-btn th-btn--ghost" data-pending-order-action="reject" data-enrollment-id="{{ $enrollment->id }}">Từ chối</button>
      <button type="button" class="th-btn th-btn--primary" data-pending-order-action="confirm" data-enrollment-id="{{ $enrollment->id }}">Xác nhận</button>
    </footer>
  </article>
</li>
