@extends('layouts.app')
@section('title', 'Giám sát hệ thống | GiaSuKetNoi — Admin')
@section('content')
@include('components.flash')
<div class="container">
  <div class="layout-with-sidebar">
    @include('components.admin-sidebar')

    <div>
      <div class="page-header">
        <div>
          <h1 class="page-header__title">Giám sát hệ thống</h1>
          <p class="page-header__desc">Tổng quan khóa học, nội dung chờ duyệt và các khóa có dấu hiệu nghỉ ngang.</p>
        </div>
      </div>

      <div id="monitor-alert-zone"></div>

      <div class="stat-grid" id="monitor-summary-grid">
        <p class="text-secondary text-sm">Đang tải…</p>
      </div>

      <section class="section">
        <div class="section__head"><h2 class="section__title">Tất cả khóa học</h2></div>
        <div class="ax-toolbar">
          <input type="search" id="c-q" class="form-input" placeholder="Tìm theo tên khóa học…" aria-label="Tìm khóa học">
          <select id="c-status" class="form-select" aria-label="Lọc theo trạng thái">
            <option value="">Mọi trạng thái</option>
            <option value="pending_approval">Chờ duyệt</option>
            <option value="published">Đang mở</option>
            <option value="rejected">Bị từ chối</option>
            <option value="draft">Bản nháp</option>
            <option value="closed">Đã đóng</option>
          </select>
          <button type="button" class="btn btn--secondary" id="c-filter">Lọc</button>
        </div>
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr><th>ID</th><th>Tên khóa học</th><th>Gia sư phụ trách</th><th>Học sinh</th><th>Trạng thái</th><th>Ngày tạo</th><th>Thao tác</th></tr>
            </thead>
            <tbody id="courses-tbody"><tr><td colspan="7" class="text-sm text-secondary">Đang tải…</td></tr></tbody>
          </table>
        </div>
        <div class="ax-pager">
          <span class="text-sm text-secondary" id="courses-total"></span>
          <div class="flex gap-2">
            <button type="button" class="btn btn--outline btn--sm" id="c-prev">← Trước</button>
            <button type="button" class="btn btn--outline btn--sm" id="c-next">Sau →</button>
          </div>
        </div>
      </section>

      <section class="section">
        <div class="section__head">
          <h2 class="section__title">Khóa học có dấu hiệu nghỉ ngang</h2>
        </div>
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr><th>Khóa học</th><th>Gia sư</th><th>Buổi bỏ lỡ</th><th>Trạng thái</th></tr>
            </thead>
            <tbody id="abandoned-tbody">
              <tr><td colspan="4" class="text-sm text-secondary">Đang tải…</td></tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </div>
</div>
@include('admin.partials.course-modals')
@endsection

@push('scripts')
<script src="{{ asset('js/admin-courses.js') }}"></script>
<script src="{{ asset('js/admin-monitor.js') }}"></script>
@endpush
