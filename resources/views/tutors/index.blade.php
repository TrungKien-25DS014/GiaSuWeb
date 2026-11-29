@extends('layouts.app')
@section('title', 'Danh sách gia sư | GiaSuWeb')
@section('body-class', 'page-tutors')
@section('content')
@php
  $qs = fn (array $over) => request()->fullUrlWithQuery(array_merge(['page' => null], $over));
  $from = $tutors->firstItem();
  $to = $tutors->lastItem();
  $icoSearch = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>';
@endphp
<div class="ts-page" id="tutor-directory">
  {{-- 1. Đầu trang + Banner quảng bá làm lớp nền full chiều rộng phía dưới --}}
  <section class="ts-hero-wrap{{ empty($bannerUrl) ? ' ts-hero-wrap--fallback' : '' }}">
    <div class="ts-hero-wrap__bg" aria-hidden="true">
      @include('partials.page-banner', ['bannerUrl' => $bannerUrl])
    </div>

    <div class="container ts-hero-wrap__inner">
      @include('components.flash')

      <header class="ts-hero" data-reveal="fade-up">
        <div class="ts-hero__text">
          <p class="ts-eyebrow">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M6 2h12a1 1 0 0 1 1 1v19l-7-4.5L5 22V3a1 1 0 0 1 1-1Z"/></svg>
            Thư viện gia sư
          </p>
          <h1 class="ts-hero__title">Tìm gia sư <mark>phù hợp</mark> với mục tiêu của bạn</h1>
          <p class="ts-hero__desc">
            Đội ngũ gia sư chất lượng cao đã qua kiểm duyệt chuyên môn. Chọn môn học, xem đánh giá học viên và kết nối nhanh chóng.
          </p>
        </div>

        {{-- Phiếu hướng dẫn "3 bước vào lớp" --}}
        <aside class="ts-steps" aria-label="Cách bắt đầu">
          <p class="ts-steps__title">Ba bước vào lớp</p>
          <ol class="ts-steps__list">
            <li><span>1</span><div><strong>Chọn môn học</strong><small>Lọc theo môn, sao, kinh nghiệm</small></div></li>
            <li><span>2</span><div><strong>Mở hồ sơ gia sư</strong><small>Xem khóa học, nhận xét, vị trí</small></div></li>
            <li><span>3</span><div><strong>Đăng ký khóa học</strong><small>Giữ chỗ ngay trong hồ sơ</small></div></li>
          </ol>
          <svg class="ts-steps__art" viewBox="0 0 120 90" aria-hidden="true">
            <rect x="14" y="58" width="92" height="14" rx="3" fill="#1F4AAA"/><rect x="14" y="58" width="92" height="4" rx="2" fill="#2563EB"/><rect x="22" y="65" width="60" height="2" fill="#9BB7F6"/>
            <rect x="22" y="42" width="80" height="14" rx="3" fill="#ED7E1D"/><rect x="22" y="42" width="80" height="4" rx="2" fill="#F2A25C"/><rect x="30" y="49" width="44" height="2" fill="#FDEFE4"/>
            <rect x="18" y="26" width="76" height="14" rx="3" fill="#2563EB"/><rect x="18" y="26" width="76" height="4" rx="2" fill="#628FF1"/><rect x="26" y="33" width="38" height="2" fill="#E5ECFD"/>
            <path d="M56 6 82 16 56 26 30 16Z" fill="#193066"/><path d="M42 20v7c0 3 7 5 14 5s14-2 14-5v-7l-14 5.5Z" fill="#1C3D88"/><path d="M82 16v12" stroke="#ED7E1D" stroke-width="2" stroke-linecap="round"/>
          </svg>
        </aside>
      </header>
    </div>
    <div class="ts-marquees">
      <p class="sr-only">HỌC ĐÚNG NGƯỜI ✦ ĐẠT ĐÚNG MỤC TIÊU ✦ BẮT ĐẦU TỪ HÔM NAY ✦</p>
      <p class="sr-only">TOÁN ✦ VẬT LÝ ✦ HÓA HỌC ✦ TIẾNG ANH ✦ NGỮ VĂN ✦ SINH HỌC ✦ LẬP TRÌNH ✦ IELTS ✦</p>
      <div class="ts-marquee ts-marquee--message" aria-hidden="true">
        <div class="ts-marquee__track ts-marquee__track--forward">
          <span class="ts-marquee__group">HỌC ĐÚNG NGƯỜI <i>✦</i> ĐẠT ĐÚNG MỤC TIÊU <i>✦</i> BẮT ĐẦU TỪ HÔM NAY <i>✦</i></span>
          <span class="ts-marquee__group">HỌC ĐÚNG NGƯỜI <i>✦</i> ĐẠT ĐÚNG MỤC TIÊU <i>✦</i> BẮT ĐẦU TỪ HÔM NAY <i>✦</i></span>
          <span class="ts-marquee__group">HỌC ĐÚNG NGƯỜI <i>✦</i> ĐẠT ĐÚNG MỤC TIÊU <i>✦</i> BẮT ĐẦU TỪ HÔM NAY <i>✦</i></span>
          <span class="ts-marquee__group">HỌC ĐÚNG NGƯỜI <i>✦</i> ĐẠT ĐÚNG MỤC TIÊU <i>✦</i> BẮT ĐẦU TỪ HÔM NAY <i>✦</i></span>
        </div>
      </div>
      <div class="ts-marquee ts-marquee--subjects" aria-hidden="true">
        <div class="ts-marquee__track ts-marquee__track--reverse">
          <span class="ts-marquee__group">TOÁN <i>✦</i> VẬT LÝ <i>✦</i> HÓA HỌC <i>✦</i> TIẾNG ANH <i>✦</i> NGỮ VĂN <i>✦</i> SINH HỌC <i>✦</i> LẬP TRÌNH <i>✦</i> IELTS <i>✦</i></span>
          <span class="ts-marquee__group">TOÁN <i>✦</i> VẬT LÝ <i>✦</i> HÓA HỌC <i>✦</i> TIẾNG ANH <i>✦</i> NGỮ VĂN <i>✦</i> SINH HỌC <i>✦</i> LẬP TRÌNH <i>✦</i> IELTS <i>✦</i></span>
          <span class="ts-marquee__group">TOÁN <i>✦</i> VẬT LÝ <i>✦</i> HÓA HỌC <i>✦</i> TIẾNG ANH <i>✦</i> NGỮ VĂN <i>✦</i> SINH HỌC <i>✦</i> LẬP TRÌNH <i>✦</i> IELTS <i>✦</i></span>
          <span class="ts-marquee__group">TOÁN <i>✦</i> VẬT LÝ <i>✦</i> HÓA HỌC <i>✦</i> TIẾNG ANH <i>✦</i> NGỮ VĂN <i>✦</i> SINH HỌC <i>✦</i> LẬP TRÌNH <i>✦</i> IELTS <i>✦</i></span>
        </div>
      </div>
    </div>
  </section>

  <div class="container">
    {{-- 2. Khối gộp: Phiếu tra cứu + Danh mục gia sư --}}
    <section class="ts-directory-sheet" aria-label="Tra cứu và danh mục gia sư" data-reveal="fade-up">
      <span class="ts-filters__tab">
        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z"/></svg>
        Phiếu tra cứu &amp; Gia sư
      </span>

      <form class="ts-filters" method="GET" action="{{ route('tutors.index') }}" role="search" aria-label="Tìm kiếm và lọc gia sư">

    <div class="ts-search">
      <label class="ts-search__field">
        <span class="sr-only">Từ khóa tìm kiếm</span>
        {!! $icoSearch !!}
        <input type="search" name="q" value="{{ $filters['q'] }}" maxlength="80" placeholder="Tìm theo tên gia sư hoặc môn dạy…" autocomplete="off">
      </label>
      <button type="submit" class="ts-btn ts-btn--primary">Tìm kiếm</button>
    </div>

    <input type="hidden" name="subject" value="{{ $filters['subject'] }}">

    {{-- Môn học: dạng "nhãn gáy sách" --}}
    <div class="ts-group">
      <p class="ts-group__label" id="ts-subject-label">Môn học</p>
      <div class="ts-chips" role="group" aria-labelledby="ts-subject-label">
        <a href="{{ $qs(['subject' => null]) }}" class="ts-chip{{ $filters['subject'] === '' ? ' is-active' : '' }}" @if($filters['subject'] === '') aria-current="true" @endif>Tất cả môn</a>
        @foreach($subjects as $s)
          <a href="{{ $qs(['subject' => $s]) }}" class="ts-chip{{ $filters['subject'] === $s ? ' is-active' : '' }}" @if($filters['subject'] === $s) aria-current="true" @endif>{{ $s }}</a>
        @endforeach
        @if($filters['subject'] !== '' && ! in_array($filters['subject'], $subjects, true))
          <span class="ts-chip is-active">{{ $filters['subject'] }}</span>
        @endif
      </div>
    </div>

    {{-- Bộ lọc dạng chọn (tự gửi form khi đổi, như cũ) --}}
    <div class="ts-selects">
      <label class="ts-select">
        <span>Đánh giá sao</span>
        <select name="rating" onchange="this.form.requestSubmit()">
          <option value="">Tất cả đánh giá</option>
          @foreach(\App\Http\Controllers\TutorDirectoryController::RATING_OPTIONS as $v => $l)<option value="{{ $v }}" @selected($filters['rating'] === (string) $v)>{{ $l }}</option>@endforeach
        </select>
      </label>
      <label class="ts-select">
        <span>Kinh nghiệm</span>
        <select name="exp" onchange="this.form.requestSubmit()">
          <option value="">Tất cả kinh nghiệm</option>
          @foreach(\App\Http\Controllers\TutorDirectoryController::EXPERIENCE_OPTIONS as $v => $l)<option value="{{ $v }}" @selected($filters['exp'] === (string) $v)>{{ $l }}</option>@endforeach
        </select>
      </label>
      <label class="ts-select">
        <span>Sắp xếp theo</span>
        <select name="sort" onchange="this.form.requestSubmit()">
          @foreach(\App\Http\Controllers\TutorDirectoryController::SORT_OPTIONS as $v => $l)<option value="{{ $v }}" @selected($filters['sort'] === $v)>{{ $l }}</option>@endforeach
        </select>
      </label>

      @if($hasFilters)
        <a href="{{ route('tutors.index') }}" class="ts-reset">
          <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
          Xóa bộ lọc
        </a>
      @endif
    </div>
  </form>

  {{-- 4. Danh sách gia sư --}}
  @if($tutors->isEmpty())
    <div class="ts-empty" role="status">
      <svg class="ts-empty__art" viewBox="0 0 120 90" aria-hidden="true">
        <rect x="8" y="76" width="104" height="5" rx="2.5" fill="#C2D3F9"/>
        <rect x="20" y="32" width="14" height="44" rx="2" fill="#9BB7F6"/><rect x="36" y="22" width="12" height="54" rx="2" fill="#2563EB"/>
        <rect x="50" y="38" width="16" height="38" rx="2" fill="#F2A25C"/>
        <rect x="70" y="30" width="12" height="46" rx="2" fill="#1F4AAA" transform="rotate(10 76 76)"/>
        <circle cx="96" cy="44" r="13" fill="none" stroke="#193066" stroke-width="3.5"/><path d="m105.5 53.5 9 9" stroke="#193066" stroke-width="3.5" stroke-linecap="round"/>
      </svg>
      @if($hasFilters)
        <p class="ts-empty__title">Không tìm thấy gia sư phù hợp</p>
        <p class="ts-empty__text">Hãy thử thay đổi từ khóa, chọn môn học khác hoặc thiết lập lại bộ lọc.</p>
        <a href="{{ route('tutors.index') }}" class="ts-btn ts-btn--primary">Xóa bộ lọc tìm kiếm</a>
      @else
        <p class="ts-empty__title">Chưa có gia sư nào được hiển thị</p>
        <p class="ts-empty__text">Hồ sơ gia sư mới đang được xét duyệt và sẽ xuất hiện sớm.</p>
      @endif
    </div>
  @else
    <div class="ts-listhead">
      <h2 class="ts-listhead__title">Danh mục gia sư</h2>
      <p class="ts-count tabular" aria-live="polite">
        Hiển thị <strong>{{ $from }}–{{ $to }}</strong> trên <strong>{{ number_format($tutors->total(), 0, ',', '.') }}</strong> gia sư
      </p>
    </div>

    <ul class="tc-grid ts-grid" id="tutor-grid" role="list">
      @foreach($tutors as $i => $tutor)
        @include('partials.tutor-scholar-card', ['tutor' => $tutor, 'delay' => ($i % 5) * 70])
      @endforeach
    </ul>

    {{-- Phân trang server-side --}}
    <div class="ts-pager">
      {{ $tutors->links() }}
    </div>
  @endif
    </section>
  </div>
</div>

@include('partials.tutor-profile-panel', ['canEnroll' => $canEnroll, 'isGuest' => $isGuest])
@endsection

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&family=Newsreader:ital,opsz,wght@0,6..72,500;0,6..72,600;0,6..72,700;1,6..72,500&display=swap">
<link rel="stylesheet" href="{{ asset('css/banner.css') }}">
{{-- Phải nạp SAU tutor-directory.css (do partial hồ sơ push ở trên) để ghi đè đúng thứ tự; mọi luật đều gắn với .page-tutors nên không ảnh hưởng trang khác --}}
<link rel="stylesheet" href="{{ asset('css/tutors-scholar.css') }}?v={{ filemtime(public_path('css/tutors-scholar.css')) }}">
@endpush