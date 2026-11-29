@extends('layouts.app')
@section('title', 'Khóa học chi tiết | GiaSuKetNoi')
@section('content')
@include('components.flash')
<div class="container" id="page-container">
      <p class="text-secondary text-sm" id="loading-msg" role="status">Đang tải khóa học…</p>

      {{-- Lỗi tải khóa học: luôn nhìn thấy được (trước đây thông báo bị ẩn cùng #loading-msg) --}}
      <div class="cd-error" id="load-error" role="alert" hidden>
        <p id="load-error-text"></p>
        <button type="button" class="btn btn--secondary btn--sm" id="btn-retry-load">Thử lại</button>
      </div>

      <div id="course-detail-root" hidden>
        <nav class="breadcrumb" aria-label="Breadcrumb">
          <a href="{{ route('student.dashboard') }}" class="breadcrumb__link">Trang chủ</a>
          <span aria-hidden="true">/</span>
          <a href="{{ route('student.courses') }}" class="breadcrumb__link">Khóa học của tôi</a>
          <span aria-hidden="true">/</span>
          <span class="breadcrumb__current" id="breadcrumb-current"></span>
        </nav>

        <div class="page-header">
          <div>
            <h1 class="page-header__title" id="course-title"></h1>
            <p class="page-header__desc" id="course-subdesc"></p>
          </div>
          <div class="page-header__actions">
            <span class="badge" id="course-status-badge"></span>
          </div>
        </div>

        <div id="access-banner"></div>

        <div class="grid grid--3">
          <section class="section section--flush content-col--wide" aria-label="Nội dung học tập">

            <article class="cd-next" id="next-session-block" aria-live="polite"></article>

            <h2 class="section__title mt-6">Tài liệu khóa học <span class="cd-count" id="materials-count"></span></h2>
            <ul class="material-list mt-4" id="materials-list" aria-live="polite">
              <li class="cd-skel" aria-hidden="true"></li>
            </ul>
            <p class="cd-note mt-2" id="materials-note" hidden>
              Video chỉ xem trực tuyến, không hỗ trợ tải xuống. Liên kết có hiệu lực 30 phút, hết hạn thì tải lại trang.
            </p>

            <div id="rating-block"></div>
          </section>

          <aside>
            <article class="card">
              <div class="card__body">
                <h2 class="tutor-detail__subheading tutor-detail__subheading--flush">Lịch buổi livestream</h2>
                <p class="text-sm text-secondary mt-2" id="sessions-summary"></p>
                <ol class="timeline mt-4" id="sessions-timeline"></ol>
                <a class="btn btn--secondary btn--sm btn--block mt-4" href="{{ route('student.schedule') }}">Xem thời khóa biểu</a>
              </div>
            </article>
          </aside>
        </div>
      </div>
    </div>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/course-detail.css') }}">
<style>
  .live-room__grid { display: flex; flex-wrap: wrap; gap: var(--space-3); margin-top: var(--space-3); }
  .live-room video { width: 100%; max-width: 320px; border-radius: var(--radius-md); background: #000; }
</style>
@endpush

@push('scripts')
<script>window.GS_PAGE = { enrollmentId: @json($enrollment->id), scheduleUrl: @json(route('student.schedule')), coursesUrl: @json(route('student.courses')) };</script>
<script src="https://cdn.jsdelivr.net/npm/livekit-client/dist/livekit-client.umd.min.js"></script>
<script src="{{ asset('js/live-room.js') }}"></script>
<script src="{{ asset('js/gs-time.js') }}"></script>
<script src="{{ asset('js/course-detail.js') }}"></script>
@endpush
