@extends('layouts.app')
@section('title', 'Trang chủ | GiaSuKetNoi — Admin')
@section('body-class', 'admin-home-page')
@section('main-class', 'admin-home-main')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin-home.css') }}?v={{ filemtime(public_path('css/admin-home.css')) }}">
<link rel="stylesheet" href="{{ asset('css/admin-page-shell.css') }}?v={{ filemtime(public_path('css/admin-page-shell.css')) }}">
@endpush
@section('content')
<div class="admin-home">
  @include('components.flash')

  <x-admin-page-shell
    theme="admin-home"
    eyebrow="BẢNG ĐIỀU KHIỂN QUẢN TRỊ"
    :title="'Chào '.auth()->user()->full_name"
  >
    <x-slot:sidebar-footer>
      <strong>Hệ thống hoạt động</strong>
      <span><i aria-hidden="true"></i><b id="online-users">—</b> người đang trực tuyến</span>
    </x-slot:sidebar-footer>
    <x-slot:hero-meta>
      <p class="admin-home__date" id="admin-home-date"></p>
    </x-slot:hero-meta>
    <x-slot:hero-actions>
          <span class="admin-home__pending-total"><strong id="pending-total">—</strong> mục chờ duyệt</span>
          <a href="{{ route('admin.approvals') }}" class="admin-home__button admin-home__button--gold">
            Duyệt ngay
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
          </a>
    </x-slot:hero-actions>

      <div class="admin-home__dashboard">
        <section class="admin-home__pending-grid" id="pending-grid" aria-label="Mục chờ xử lý" aria-live="polite">
          <p class="admin-home__loading">Đang tải số liệu…</p>
        </section>

        <section class="admin-home__kpis" id="summary-grid" aria-label="Chỉ số chính" aria-live="polite">
          <p class="admin-home__loading">Đang tải số liệu…</p>
        </section>

        <section class="admin-home__row admin-home__row--charts" aria-label="Thống kê">
          <article class="admin-home__card">
            <div class="admin-home__card-head">
              <div>
                <h2>Người dùng mới</h2>
                <p>7 ngày gần nhất so với 7 ngày trước</p>
              </div>
              <div class="admin-home__legend"><span><i></i>Tuần này</span><span><i class="is-previous"></i>Tuần trước</span></div>
            </div>
            <svg class="admin-home__chart" id="user-chart" viewBox="0 0 640 250" role="img" aria-label="Biểu đồ người dùng mới trong hai tuần gần nhất"></svg>
          </article>

          <article class="admin-home__card">
            <div class="admin-home__card-head">
              <div>
                <h2>Khóa học theo môn</h2>
                <p>Các khóa học đang mở</p>
              </div>
            </div>
            <div class="admin-home__donut-wrap">
              <svg class="admin-home__donut" id="subject-chart" viewBox="0 0 140 140" role="img" aria-label="Phân bố khóa học đang mở theo môn"></svg>
              <ul class="admin-home__donut-legend" id="subject-legend"></ul>
            </div>
          </article>
        </section>

        <section class="admin-home__row admin-home__row--work" aria-label="Công việc và hoạt động">
          <article class="admin-home__card">
            <div class="admin-home__card-head"><h2>Việc cần làm</h2></div>
            <div class="admin-home__work-list" id="todo-grid" aria-live="polite">
              <p class="admin-home__loading">Đang tải…</p>
            </div>
          </article>

          <article class="admin-home__card">
            <div class="admin-home__card-head"><h2>Nghiệm thu nội dung</h2></div>
            <div class="admin-home__work-list" id="review-list">
              <p class="admin-home__loading">Đang tải…</p>
            </div>
          </article>

          <article class="admin-home__card">
            <div class="admin-home__card-head"><h2>Hoạt động gần đây</h2></div>
            <ul class="admin-home__activity" id="activity-list">
              <li class="admin-home__loading">Đang tải…</li>
            </ul>
          </article>
        </section>

        <section class="admin-home__row admin-home__row--tables" aria-label="Gia sư và hiệu suất">
          <article class="admin-home__card">
            <div class="admin-home__card-head">
              <div>
                <h2>Gia sư nổi bật</h2>
                <p>Xếp theo đánh giá tháng hiện tại</p>
              </div>
              <a href="{{ route('admin.users', ['role' => 'teacher']) }}" class="admin-home__button admin-home__button--soft">Xem tất cả</a>
            </div>
            <div class="admin-home__table-scroll">
              <table class="admin-home__table">
                <thead><tr><th>Gia sư</th><th>Môn</th><th class="admin-home__hide-small">Khóa dạy</th><th class="admin-home__align-right">Đánh giá</th></tr></thead>
                <tbody id="featured-teachers">
                  <tr><td colspan="4" class="admin-home__empty">Đang tải…</td></tr>
                </tbody>
              </table>
            </div>
          </article>

          <article class="admin-home__card">
            <div class="admin-home__card-head">
              <div>
                <h2>Hiệu suất</h2>
                <p>Tổng quan theo dữ liệu hiện có</p>
              </div>
            </div>
            <div class="admin-home__performance" id="performance-list">
              <p class="admin-home__loading">Đang tải…</p>
            </div>
          </article>
        </section>
    </x-admin-page-shell>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/admin-home.js') }}?v={{ filemtime(public_path('js/admin-home.js')) }}"></script>
@endpush
