@extends('layouts.app')
@section('title', 'Khóa học chi tiết | GiaSuKetNoi')
@section('content')
@include('components.flash')
<div class="container student-course-detail" id="page-container">
  <p class="text-secondary text-sm" id="loading-msg" role="status">Đang tải khóa học…</p>

  <div class="cd-error" id="load-error" role="alert" hidden>
    <p id="load-error-text"></p>
    <button type="button" class="btn btn--secondary btn--sm" id="btn-retry-load">Thử lại</button>
  </div>

  <div id="course-detail-root" hidden>
    <nav class="breadcrumb student-course-detail__breadcrumb" aria-label="Breadcrumb">
      <a href="{{ route('student.dashboard') }}" class="breadcrumb__link">Trang chủ</a>
      <span aria-hidden="true">/</span>
      <a href="{{ route('student.courses') }}" class="breadcrumb__link">Khóa học của tôi</a>
      <span aria-hidden="true">/</span>
      <span class="breadcrumb__current" id="breadcrumb-current"></span>
    </nav>

    <header class="student-course-detail__header">
      <div class="student-course-detail__title-row">
        <h1 class="student-course-detail__title" id="course-title"></h1>
        <span class="badge" id="course-status-badge"></span>
      </div>
      <div class="student-course-detail__meta" id="course-subdesc"></div>
    </header>

    <div id="access-banner"></div>

    <div class="student-course-detail__layout">
      <section class="student-course-detail__main" aria-label="Nội dung học tập">
        <article class="cd-next student-course-detail__hero" id="next-session-block" aria-live="polite"></article>

        <h2 class="student-course-detail__section-heading">
          Tài liệu khóa học <small id="materials-count"></small>
        </h2>
        <ul class="material-list student-course-detail__materials" id="materials-list" aria-live="polite">
          <li class="cd-skel" aria-hidden="true"></li>
        </ul>
        <p class="cd-note student-course-detail__materials-note" id="materials-note" hidden>
          Video chỉ xem trực tuyến, không hỗ trợ tải xuống. Liên kết có hiệu lực 30 phút, hết hạn thì tải lại trang.
        </p>

      </section>

      <aside class="student-course-detail__side">
        <article class="card student-course-detail__schedule-card">
          <div class="card__body">
            <h2 class="student-course-detail__schedule-title">Lịch buổi livestream</h2>
            <p class="text-sm text-secondary mt-2" id="sessions-summary"></p>
            <ol class="timeline student-course-detail__timeline mt-4" id="sessions-timeline"></ol>
            <a class="btn btn--secondary btn--sm btn--block mt-4" href="{{ route('student.schedule') }}">Xem thời khóa biểu</a>
          </div>
        </article>
      </aside>
    </div>
  </div>

      <section class="teacher-live student-live-page" id="student-live-page" data-live-role="student" hidden>
        <a class="teacher-live__back" href="{{ route('student.courses.show', ['enrollment' => $enrollment->id]) }}">← Quay lại khóa học</a>
        <header class="teacher-live__header">
          <div>
            <span class="teacher-live__eyebrow">PHÒNG LIVE</span>
            <h1 data-live-session-title>Phòng live</h1>
            <p data-live-session-details></p>
          </div>
          <button type="button" class="teacher-live__materials-button" data-live-materials aria-label="Mở tài liệu buổi học">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m0 0 4-4m-4 4-4-4M5 17v4h14v-4"/></svg>
            <span>Lấy tài liệu</span>
            <span class="teacher-live__materials-count" data-material-count hidden>0</span>
          </button>
        </header>
        <div class="teacher-live__error" data-live-error role="alert" hidden>
          <span data-live-error-message></span>
          <button type="button" class="teacher-live__button" data-live-retry hidden>Thử kết nối lại</button>
        </div>
        <section class="teacher-live__stage" aria-label="Phòng học trực tuyến">
          <div class="teacher-live__room live-room" data-live-room>
            <p class="teacher-live__preparing" role="status">Đang kết nối…</p>
          </div>
        </section>
      </section>
    </div>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/course-detail.css') }}?v={{ filemtime(public_path('css/course-detail.css')) }}">
<link rel="stylesheet" href="{{ asset('css/teacher-live-room.css') }}?v={{ filemtime(public_path('css/teacher-live-room.css')) }}">
@endpush

@push('scripts')
<script>window.GS_PAGE = {
  enrollmentId: @json($enrollment->id),
  scheduleUrl: @json(route('student.schedule')),
  coursesUrl: @json(route('student.courses')),
  userName: @json(auth()->user()->full_name),
  avatarUrl: @json(auth()->user()->avatar_url)
};</script>
<script src="https://cdn.jsdelivr.net/npm/livekit-client/dist/livekit-client.umd.min.js"></script>
<script src="{{ asset('js/live-room.js') }}?v={{ filemtime(public_path('js/live-room.js')) }}"></script>
<script src="{{ asset('js/gs-time.js') }}"></script>
<script src="{{ asset('js/session-rating.js') }}?v={{ filemtime(public_path('js/session-rating.js')) }}"></script>
<script src="{{ asset('js/course-detail.js') }}?v={{ filemtime(public_path('js/course-detail.js')) }}"></script>
@endpush
