@extends('layouts.app')
@section('title', 'Trang chủ | GiaSuKetNoi — Admin')
@section('content')
@include('components.flash')
<div class="container">
      <div class="layout-with-sidebar">
        @include('components.admin-sidebar')

        <div>
          <div class="page-header">
            <div>
              <h1 class="page-header__title">Chào Admin</h1>
              <p class="page-header__desc">Tổng quan vận hành hôm nay — hồ sơ gia sư chờ duyệt, nội dung cộng đồng và các khóa học cần theo dõi.</p>
            </div>
          </div>

          <div class="grid grid--4" id="summary-grid" aria-live="polite">
            <p class="text-secondary text-sm">Đang tải…</p>
          </div>

          <section class="section">
            <div class="section__head">
              <div>
                <h2 class="section__title">Việc cần làm</h2>
                <p class="section__subtitle">Ưu tiên xử lý các mục đang chờ.</p>
              </div>
            </div>
            <div class="grid grid--3" id="todo-grid" aria-live="polite">
              <p class="text-secondary text-sm">Đang tải…</p>
            </div>
          </section>

          <section class="section">
            <div class="section__head">
              <div>
                <h2 class="section__title">Xem xét &amp; nghiệm thu nội dung minh bạch</h2>
                <p class="section__subtitle">Bảng thành tích và cộng đồng đều công khai — Admin xem trực tiếp trang mà Học sinh, Gia sư và khách nhìn thấy để đối chiếu trước khi nghiệm thu.</p>
              </div>
            </div>
            <div class="grid grid--2">
              <article class="card">
                <div class="card__body">
                  <h3 class="tutor-detail__subheading tutor-detail__subheading--flush" style="display:flex;align-items:center;gap:var(--space-2)">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/></svg>
                    <span>Thành tích (Học sinh &amp; Gia sư)</span>
                  </h3>
                  <p class="text-secondary text-sm mt-2">Xem bảng vinh danh học sinh, bảng xếp hạng gia sư và các yêu cầu đang chờ duyệt trên cùng một trang dùng chung.</p>
                  <ul class="flex-col gap-2 mt-4 text-sm text-secondary" id="achievements-preview-list">
                    <li>Đang tải…</li>
                  </ul>
                </div>
                <div class="card__footer">
                  <span class="text-tertiary text-sm">Trang dùng chung: /achievements</span>
                  <a href="{{ route('achievements') }}" class="btn btn--primary btn--sm">Mở trang thành tích</a>
                </div>
              </article>
              <article class="card">
                <div class="card__body">
                  <h3 class="tutor-detail__subheading tutor-detail__subheading--flush" style="display:flex;align-items:center;gap:var(--space-2)">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                    <span>Cộng đồng</span>
                  </h3>
                  <p class="text-secondary text-sm mt-2">Xem toàn bộ bài đăng công khai và những bài đang chờ Admin duyệt hiển thị.</p>
                  <ul class="flex-col gap-2 mt-4 text-sm text-secondary" id="posts-preview-list">
                    <li>Đang tải…</li>
                  </ul>
                </div>
                <div class="card__footer">
                  <span class="text-tertiary text-sm">Trang dùng chung: /community</span>
                  <a href="{{ route('community') }}" class="btn btn--primary btn--sm">Mở trang cộng đồng</a>
                </div>
              </article>
            </div>
          </section>
        </div>
      </div>
    </div>
@endsection

@push('scripts')
<script src="{{ asset('js/admin-home.js') }}"></script>
@endpush
