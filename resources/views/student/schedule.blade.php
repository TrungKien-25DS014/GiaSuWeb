@extends('layouts.app')
@section('title', 'Thời khóa biểu | GiaSuKetNoi')
@section('content')
<div class="container sched" id="student-schedule">
  @include('components.flash')

  <div class="page-header">
    <div>
      <h1 class="page-header__title">Thời khóa biểu</h1>
      <p class="page-header__desc">Lịch các buổi livestream của những khóa bạn đã đăng ký. Giờ theo múi giờ Việt Nam (GMT+7).</p>
    </div>
  </div>

  {{-- Buổi tiếp theo --}}
  <section class="sched-next" id="sched-next" aria-live="polite" aria-label="Buổi tiếp theo"></section>

  {{-- Thanh điều hướng tuần --}}
  <div class="sched-toolbar" id="sched-toolbar" role="group" aria-label="Chuyển tuần">
    <div class="sched-toolbar__nav">
      <button type="button" class="btn btn--secondary btn--sm" id="sched-prev" aria-label="Tuần trước">‹ Tuần trước</button>
      <button type="button" class="btn btn--secondary btn--sm" id="sched-today">Hôm nay</button>
      <button type="button" class="btn btn--secondary btn--sm" id="sched-nextweek" aria-label="Tuần sau">Tuần sau ›</button>
    </div>
    <h2 class="sched-toolbar__label" id="sched-label" aria-live="polite"></h2>
    <ul class="sched-legend" aria-label="Chú thích trạng thái">
      <li><span class="sched-dot sched-dot--upcoming" aria-hidden="true"></span>Chưa diễn ra</li>
      <li><span class="sched-dot sched-dot--live" aria-hidden="true"></span>Đang diễn ra</li>
      <li><span class="sched-dot sched-dot--completed" aria-hidden="true"></span>Hoàn tất</li>
      <li><span class="sched-dot sched-dot--missed" aria-hidden="true"></span>Bỏ lỡ</li>
      <li><span class="sched-dot sched-dot--pending" aria-hidden="true"></span>Chờ xác nhận</li>
    </ul>
  </div>

  <div class="sched-error" id="sched-error" role="alert" hidden>
    <span id="sched-error-text"></span>
    <button type="button" class="btn btn--secondary btn--sm" id="sched-retry">Thử lại</button>
  </div>

  <div id="sched-body" aria-busy="false"></div>
</div>

{{-- Chi tiết một buổi --}}
<div class="sched-modal" id="sched-modal" hidden>
  <div class="sched-modal__backdrop" data-sched-close></div>
  <div class="sched-modal__panel" role="dialog" aria-modal="true" aria-labelledby="sched-modal-title" tabindex="-1">
    <button type="button" class="sched-modal__close" data-sched-close aria-label="Đóng">×</button>
    <div id="sched-modal-body"></div>
  </div>
</div>

<script type="application/json" id="schedule-data">@json($payload)</script>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/student-schedule.css') }}">
@endpush

@push('scripts')
<script>window.GS_PAGE = { coursesUrl: @json(route('student.courses')) };</script>
<script src="{{ asset('js/gs-time.js') }}"></script>
<script src="{{ asset('js/student-schedule.js') }}"></script>
@endpush
