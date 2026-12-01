@extends('layouts.app')
@section('title', 'Giám sát hệ thống | GiaSuKetNoi — Admin')
@section('body-class', 'admin-monitor-page')
@section('main-class', 'admin-monitor-main')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin-monitor.css') }}?v={{ filemtime(public_path('css/admin-monitor.css')) }}">
<link rel="stylesheet" href="{{ asset('css/admin-page-shell.css') }}?v={{ filemtime(public_path('css/admin-page-shell.css')) }}">
@endpush
@section('content')
<div class="admin-monitor">
  @include('components.flash')

  <x-admin-page-shell
    theme="admin-monitor"
    eyebrow="TRUNG TÂM VẬN HÀNH"
    title="Giám sát hệ thống"
    sidebar-title="Giám sát hệ thống"
    sidebar-note="Trạng thái vận hành trực tiếp"
  >
    <x-slot:hero-meta>
      <p class="admin-monitor__updated" id="updated">Đang tải trạng thái…</p>
    </x-slot:hero-meta>
    <x-slot:hero-actions>
          <span class="admin-monitor__health">
            <i class="admin-monitor__live" aria-hidden="true"></i>
            <span id="liveText">Đang kiểm tra hệ thống</span>
          </span>
          <button type="button" class="admin-monitor__button admin-monitor__button--gold" id="refresh">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
            Làm mới
          </button>
    </x-slot:hero-actions>

      <div class="admin-monitor__dashboard">
        <section class="admin-monitor__summary" id="monitor-summary-grid" aria-label="Số liệu tổng quan" aria-live="polite">
          <p class="admin-monitor__loading">Đang tải số liệu…</p>
        </section>

        <section class="admin-monitor__row admin-monitor__row--charts" aria-label="Biểu đồ giám sát">
          <article class="admin-monitor__card">
            <div class="admin-monitor__card-head">
              <div><h2>Buổi học bị bỏ lỡ</h2><p>8 tuần gần nhất</p></div>
              <div class="admin-monitor__legend"><span><i></i>Mỗi tuần</span><span><i class="is-gold"></i>Cao nhất</span></div>
            </div>
            <svg class="admin-monitor__chart" id="barChart" viewBox="0 0 640 240" role="img" aria-label="Số buổi học bị bỏ lỡ trong 8 tuần gần nhất"></svg>
          </article>
          <article class="admin-monitor__card">
            <div class="admin-monitor__card-head"><div><h2>Trạng thái khóa học</h2><p>Toàn hệ thống</p></div></div>
            <div class="admin-monitor__donut-wrap">
              <svg class="admin-monitor__donut" id="donut" viewBox="0 0 140 140" role="img" aria-label="Phân bố trạng thái khóa học"></svg>
              <ul class="admin-monitor__donut-legend" id="donutLegend"></ul>
            </div>
          </article>
        </section>

        <section class="admin-monitor__row">
          <article class="admin-monitor__card">
            <div class="admin-monitor__card-head">
              <div><h2>Khóa học có dấu hiệu nghỉ ngang</h2><p>Các khóa đã nghỉ ngang và đang có buổi học bị bỏ lỡ</p></div>
              <span class="admin-monitor__count-pill" id="abCount">Đang tải…</span>
            </div>
            <div class="admin-monitor__table-scroll">
              <table class="admin-monitor__table">
                <thead><tr><th>Khóa học</th><th>Gia sư</th><th>Buổi bỏ lỡ</th><th>Trạng thái</th></tr></thead>
                <tbody id="abandoned-tbody"><tr><td colspan="4" class="admin-monitor__empty">Đang tải…</td></tr></tbody>
              </table>
            </div>
          </article>
        </section>

        <section class="admin-monitor__row">
          <article class="admin-monitor__card">
            <div class="admin-monitor__card-head"><div><h2>Tất cả khóa học</h2><p>Tìm kiếm, lọc trạng thái và xem chi tiết khóa học</p></div></div>
            <div class="admin-monitor__tools">
              <input type="search" id="c-q" placeholder="Tìm theo tên khóa học…" aria-label="Tìm khóa học">
              <select id="c-status" aria-label="Lọc theo trạng thái">
                <option value="">Mọi trạng thái</option>
                <option value="pending_approval">Chờ duyệt</option>
                <option value="published">Đang mở</option>
                <option value="rejected">Bị từ chối</option>
                <option value="draft">Bản nháp</option>
                <option value="closed">Đã đóng</option>
              </select>
              <button type="button" class="admin-monitor__button" id="c-filter">Lọc</button>
            </div>
            <div class="admin-monitor__table-scroll">
              <table class="admin-monitor__table admin-monitor__table--courses">
                <thead><tr><th class="admin-monitor__hide-small">ID</th><th>Tên khóa học</th><th>Gia sư phụ trách</th><th>Học sinh</th><th>Trạng thái</th><th class="admin-monitor__hide-small">Ngày tạo</th><th class="admin-monitor__align-right">Thao tác</th></tr></thead>
                <tbody id="courses-tbody"><tr><td colspan="7" class="admin-monitor__empty">Đang tải…</td></tr></tbody>
              </table>
            </div>
            <div class="admin-monitor__pager">
              <span id="courses-total" aria-live="polite"></span>
              <div class="admin-monitor__pager-buttons">
                <button type="button" class="admin-monitor__button admin-monitor__button--soft" id="c-prev">← Trước</button>
                <button type="button" class="admin-monitor__button admin-monitor__button--soft" id="c-next">Sau →</button>
              </div>
            </div>
          </article>
        </section>
        <div id="monitor-alert-zone" aria-live="polite"></div>
    </x-admin-page-shell>
</div>
@include('admin.partials.course-modals')
@endsection

@push('scripts')
<script src="{{ asset('js/admin-courses.js') }}"></script>
<script src="{{ asset('js/admin-monitor.js') }}?v={{ filemtime(public_path('js/admin-monitor.js')) }}"></script>
@endpush
