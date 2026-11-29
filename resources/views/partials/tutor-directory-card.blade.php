{{-- Card gia sư dùng chung cho trang chủ gia sư và /tutors. Bấm vào card -> mở khung thông tin nổi (public/js/tutor-panel.js).
     Biến truyền vào: $tutor (TeacherProfile đã nạp qua TutorDirectoryService::publicQuery), $ownTeacherId (tùy chọn), $rank (tùy chọn, 1..n). --}}
@php
  $dir = \App\Services\TutorDirectoryService::class;
  $tUser = $tutor->user;
  $name = $tUser?->full_name ?: 'Gia sư';
  $subjects = $dir::subjectsOf($tutor);
  $rating = $dir::displayRating($tutor);
  $loc = $dir::publicLocation($tutor);
  $online = $dir::isOnline($tutor);
  $isOwn = ($ownTeacherId ?? null) === $tutor->id;
  $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
  $initials = mb_strtoupper(mb_substr($words[0] ?? 'G', 0, 1).(count($words) > 1 ? mb_substr(end($words), 0, 1) : ''));
  $visibleSubjects = array_slice($subjects, 0, 3);
  $moreSubjects = count($subjects) - count($visibleSubjects);
@endphp
<article class="tdc{{ $isOwn ? ' tdc--own' : '' }}"
         data-tutor-card
         data-teacher-id="{{ $tutor->id }}"
         data-name="{{ $name }}"
         data-avatar="{{ $tUser?->avatar_url }}"
         data-subjects="{{ implode('|', $subjects) }}"
         @if($loc) data-lat="{{ $loc['lat'] }}" data-lng="{{ $loc['lng'] }}" @endif>
  @isset($rank)<span class="tdc__rank" title="Xếp hạng theo điểm sao trung bình tháng này">Top {{ $rank }}</span>@endisset
  <div class="tdc__top">
    @if($tUser?->avatar_url)
      <img class="tdc__avatar" src="{{ $tUser->avatar_url }}" alt="" loading="lazy" onerror="this.replaceWith(Object.assign(document.createElement('span'),{className:'tdc__avatar tdc__avatar--initials',textContent:this.dataset.initials}))" data-initials="{{ $initials }}">
    @else
      <span class="tdc__avatar tdc__avatar--initials" aria-hidden="true">{{ $initials }}</span>
    @endif
    <div class="tdc__id">
      <h3 class="tdc__name">
        <button type="button" class="tdc__open" data-tutor-open aria-haspopup="dialog" aria-label="Xem thông tin gia sư {{ $name }}">{{ $name }}</button>
      </h3>
      @if($online)<span class="tdc__online"><span class="status-dot status-dot--live" aria-hidden="true"></span>Đang online</span>@endif
      @if($isOwn)<span class="tdc__own">Hồ sơ của bạn</span>@endif
    </div>
  </div>

  <p class="tdc__rating">
    @if($rating !== null)
      <span class="rating" aria-label="{{ number_format($rating, 1) }} trên 5 sao">
        @for($i = 1; $i <= 5; $i++)<span class="rating__star{{ $i <= round($rating) ? ' rating__star--filled' : '' }}" aria-hidden="true">★</span>@endfor
      </span>
      <strong>{{ number_format($rating, 1) }}</strong>
      <span class="tdc__muted">({{ $tutor->ratings_count }} đánh giá)</span>
    @else
      <span class="tdc__muted">Chưa có đánh giá</span>
    @endif
  </p>

  <ul class="tdc__subjects" aria-label="Môn dạy">
    @forelse($visibleSubjects as $subject)
      <li>{{ $subject }}</li>
    @empty
      <li class="tdc__subjects-empty">Chưa cập nhật môn dạy</li>
    @endforelse
    @if($moreSubjects > 0)<li class="tdc__subjects-more">+{{ $moreSubjects }}</li>@endif
  </ul>

  <p class="tdc__bio">{{ $tutor->bio ? \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/u', ' ', $tutor->bio)), 100) : 'Gia sư chưa cập nhật phần giới thiệu.' }}</p>

  <p class="tdc__meta">
    <span>{{ $tutor->published_courses_count }} lớp đang mở</span>
    @if($tutor->experience_years !== null)<span>{{ $tutor->experience_years }} năm kinh nghiệm</span>@endif
    @isset($tutor->month_ratings_count)<span>{{ $tutor->month_ratings_count }} đánh giá trong tháng</span>@endisset
  </p>
</article>
