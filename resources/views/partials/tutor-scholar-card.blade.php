{{-- Thẻ gia sư kiểu "thẻ thư viện" — dùng chung cho /tutors và trang chủ của khách, học sinh, gia sư.
     Biến tùy chọn: $delay (ms), $rank, $ownTeacherId, $asListItem (mặc định true).
     Giữ nguyên các "móc" mà public/js/tutor-directory.js đọc: [data-tutor-card], data-teacher-id, [data-tutor-open],
     .tc__name, .tc__avatar (+ img), .tc__subjects li, class is-selected. Chỉ hiển thị dữ liệu có thật. --}}
@php
  $tName = $tutor->user?->full_name ?: 'Gia sư';
  $tAvatar = $tutor->user?->avatar_url;
  $tSubjects = collect(preg_split('/[,;]+/u', (string) $tutor->subjects))->map(fn ($s) => trim($s))->filter();
  $tSubjectsShown = $tSubjects->take(3);
  $tSubjectsMore = $tSubjects->count() - $tSubjectsShown->count();
  $tHasRating = ($tutor->ratings_count ?? 0) > 0;
  $tExp = $tutor->experience_years;
  $tCourses = (int) ($tutor->published_courses_count ?? 0);
  $tOnline = (bool) ($tutor->is_online_now ?? false);
  $tLocation = ($asListItem ?? true) ? null : \App\Services\TutorDirectoryService::publicLocation($tutor);
  $tIsOwn = isset($ownTeacherId) && (string) $ownTeacherId === (string) $tutor->id;
@endphp
@if($asListItem ?? true)
<li class="tc ts-card" data-tutor-card data-teacher-id="{{ $tutor->id }}" data-name="{{ $tName }}" data-avatar="{{ $tAvatar }}" data-subjects="{{ $tSubjects->implode('|') }}" @if($tLocation) data-lat="{{ $tLocation['lat'] }}" data-lng="{{ $tLocation['lng'] }}" @endif>
@else
<article class="tc ts-card" data-tutor-card data-teacher-id="{{ $tutor->id }}" data-name="{{ $tName }}" data-avatar="{{ $tAvatar }}" data-subjects="{{ $tSubjects->implode('|') }}" @if($tLocation) data-lat="{{ $tLocation['lat'] }}" data-lng="{{ $tLocation['lng'] }}" @endif>
@endif
  <div class="ts-card__paper" @isset($delay) data-reveal="fade-up" data-reveal-delay="{{ $delay }}" @endisset>

    {{-- Dải bookmark: điểm sao trung bình (chỉ hiện khi đã có đánh giá) --}}
    @if($tHasRating)
      <span class="ts-card__ribbon" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="13" height="13"><path fill="currentColor" d="m12 2.5 2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.4 6.1 20.5l1.2-6.5L2.5 9.4l6.6-.9L12 2.5Z"/></svg>
        <b>{{ number_format($tutor->rating_avg_month, 1) }}</b>
      </span>
    @endif

    <div class="ts-card__head">
      <span class="ts-card__avatar tc__avatar">
        <span class="ts-card__initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($tName, 0, 1)) }}</span>
        @if($tAvatar)
          <img src="{{ $tAvatar }}" alt="" width="72" height="72" loading="lazy" onerror="this.remove()">
        @endif
        @if($tOnline)<span class="ts-card__dot" title="Đang online"></span>@endif
      </span>
      <div class="ts-card__id">
        <h3 class="ts-card__name tc__name">{{ $tName }}</h3>
        @if($tOnline)
          <span class="ts-card__online"><i aria-hidden="true"></i>Đang online</span>
        @else
          <span class="ts-card__role">Gia sư đã kiểm duyệt</span>
        @endif
        @if($tIsOwn)
          <span class="ts-card__role">Hồ sơ của bạn</span>
        @endif
        @if($tutor->is_featured ?? false)
          <span class="ts-card__featured">Gia sư nổi bật</span>
        @endif
        @isset($rank)
          <span class="ts-card__featured">Top {{ $rank }}</span>
        @endisset
      </div>
    </div>

    <div class="ts-card__section">
      <p class="ts-card__label">Môn giảng dạy</p>
      @if($tSubjectsShown->isNotEmpty())
        <ul class="ts-card__subjects tc__subjects" aria-label="Môn dạy">
          @foreach($tSubjectsShown as $s)<li>{{ $s }}</li>@endforeach
          @if($tSubjectsMore > 0)<li class="ts-card__more" aria-label="và {{ $tSubjectsMore }} môn khác">+{{ $tSubjectsMore }}</li>@endif
        </ul>
      @else
        <p class="ts-card__muted">Chưa cập nhật môn dạy</p>
      @endif
    </div>

    <ul class="ts-card__facts">
      <li @if($tHasRating) aria-label="{{ number_format($tutor->rating_avg_month, 1) }} trên 5 sao, {{ $tutor->ratings_count }} đánh giá" @endif>
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9L12 3Z"/></svg>
        @if($tHasRating)<span><strong>{{ $tutor->ratings_count }}</strong> đánh giá từ học viên</span>@else<span class="is-empty">Chưa có đánh giá</span>@endif
      </li>
      @if($tExp !== null && $tExp > 0)
        <li>
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 13h18"/></svg>
          <span><strong>{{ $tExp }}</strong> năm kinh nghiệm</span>
        </li>
      @endif
      @if($tCourses > 0)
        <li>
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5Z"/><path d="M8 7h8M8 11h5"/></svg>
          <span><strong>{{ $tCourses }}</strong> khóa học đang mở</span>
        </li>
      @endif
    </ul>

    <span class="ts-card__cta" aria-hidden="true">
      Xem hồ sơ
      <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
    </span>

    {{-- Nút phủ kín thẻ: cả thẻ bấm được, vẫn đúng ngữ nghĩa nút cho bàn phím / trình đọc màn hình --}}
    <button type="button" class="ts-card__open" data-tutor-open aria-haspopup="dialog" aria-expanded="false" aria-label="Xem hồ sơ gia sư {{ $tName }}"></button>
  </div>
@if($asListItem ?? true)
</li>
@else
</article>
@endif