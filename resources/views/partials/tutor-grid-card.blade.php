{{-- Card gia sư dạng grid cũ. Biến: $tutor (TeacherProfile đã có user, ratings_count, published_courses_count, is_online_now), $delay (ms, tùy chọn).
     Chỉ hiển thị dữ liệu có thật: không có ảnh -> chữ cái đầu (không dùng ảnh giả), chưa có đánh giá -> "Chưa có đánh giá". --}}
@php
  $tName = $tutor->user?->full_name ?: 'Gia sư';
  $tAvatar = $tutor->user?->avatar_url;
  $tSubjects = collect(preg_split('/[,;]+/u', (string) $tutor->subjects))->map(fn ($s) => trim($s))->filter()->take(3);
  $tHasRating = ($tutor->ratings_count ?? 0) > 0;
  $tExp = $tutor->experience_years;
  $tCourses = (int) ($tutor->published_courses_count ?? 0);
  $tFeatured = (bool) ($tutor->is_featured ?? false);
@endphp
<li class="tc" data-tutor-card data-teacher-id="{{ $tutor->id }}">
  <div class="tc__card" @isset($delay) data-reveal="fade-up" data-reveal-delay="{{ $delay }}" @endisset>
    <div class="tc__top">
      <span class="tc__avatar">
        <span class="tc__initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($tName, 0, 1)) }}</span>
        @if($tAvatar)
          <img src="{{ $tAvatar }}" alt="" width="72" height="72" loading="lazy" onerror="this.remove()">
        @endif
        @if($tutor->is_online_now ?? false)<span class="tc__dot" title="Đang online"></span>@endif
      </span>
      <span class="tc__badges">
        @if($tFeatured)<span class="tc__featured">Nổi bật</span>@endif
        @if($tutor->is_online_now ?? false)<span class="tc__online">Đang online</span>@endif
      </span>
    </div>
    <div class="tc__body">
      <h3 class="tc__name">{{ $tName }}</h3>
      @if($tSubjects->isNotEmpty())
        <ul class="tc__subjects" aria-label="Môn dạy">
          @foreach($tSubjects as $s)<li>{{ $s }}</li>@endforeach
        </ul>
      @else
        <p class="tc__muted">Chưa cập nhật môn dạy</p>
      @endif
      <ul class="tc__meta">
        <li class="tc__rating" @if($tHasRating) aria-label="{{ number_format($tutor->rating_avg_month, 1) }} trên 5 sao, {{ $tutor->ratings_count }} đánh giá" @endif>
          <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="m12 2.5 2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.4 6.1 20.5l1.2-6.5L2.5 9.4l6.6-.9L12 2.5Z"/></svg>
          @if($tHasRating)<strong>{{ number_format($tutor->rating_avg_month, 1) }}</strong><span>({{ $tutor->ratings_count }})</span>@else<span>Chưa có đánh giá</span>@endif
        </li>
        @if($tExp !== null && $tExp > 0)<li>{{ $tExp }} năm kinh nghiệm</li>@endif
        @if($tCourses > 0)<li>{{ $tCourses }} khóa học</li>@endif
      </ul>
    </div>
    <span class="tc__cta" aria-hidden="true">Xem hồ sơ <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg></span>
    {{-- Nút phủ kín card: toàn bộ card bấm được, vẫn đúng ngữ nghĩa nút cho bàn phím / trình đọc màn hình --}}
    <button type="button" class="tc__open" data-tutor-open aria-haspopup="dialog" aria-expanded="false" aria-label="Xem hồ sơ gia sư {{ $tName }}"></button>
  </div>
</li>
