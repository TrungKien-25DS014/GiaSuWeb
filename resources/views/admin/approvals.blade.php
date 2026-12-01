@extends('layouts.app')
@section('title', 'Duyệt hồ sơ & nội dung | GiaSuKetNoi — Admin')
@section('body-class', 'admin-approvals-page')
@section('main-class', 'admin-approvals-main')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin-approvals.css') }}?v={{ filemtime(public_path('css/admin-approvals.css')) }}">
<link rel="stylesheet" href="{{ asset('css/admin-page-shell.css') }}?v={{ filemtime(public_path('css/admin-page-shell.css')) }}">
@endpush

@section('content')
<div class="admin-approvals">
  @include('components.flash')

  <x-admin-page-shell
    theme="admin-approvals"
    eyebrow="TRUNG TÂM QUẢN TRỊ"
    title="Duyệt nội dung"
    description="Hồ sơ gia sư, khóa học, bài đăng và yêu cầu thành tích đang chờ xét duyệt."
    sidebarTitle="Duyệt nội dung"
    sidebarNote="Cập nhật trực tiếp"
    id="approvals-root"
  >
    <x-slot:sidebar-footer>
      <strong>Duyệt nội dung</strong>
      <span><i aria-hidden="true"></i>Cập nhật trực tiếp</span>
    </x-slot:sidebar-footer>

    <x-slot:hero-actions>
      <span class="admin-approvals__total-pill"><strong id="total-pending">—</strong> mục chờ duyệt</span>
    </x-slot:hero-actions>

    <div class="admin-approvals__dashboard">
      <nav class="admin-approvals__tabs" id="approval-tabs" role="tablist" aria-label="Chuyển tab duyệt">
        <button type="button" class="admin-approvals__tab is-active" id="approval-tab-teachers" role="tab" aria-selected="true" aria-controls="approval-list" data-tab="teachers">
          <span class="admin-approvals__tab-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M16 11h6"/></svg></span>
          <span class="admin-approvals__tab-label">Hồ sơ gia sư</span>
          <span class="admin-approvals__tab-count" data-count="teachers">—</span>
        </button>
        <button type="button" class="admin-approvals__tab admin-approvals__tab--sky" id="approval-tab-posts" role="tab" aria-selected="false" aria-controls="approval-list" data-tab="posts">
          <span class="admin-approvals__tab-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg></span>
          <span class="admin-approvals__tab-label">Bài đăng cộng đồng</span>
          <span class="admin-approvals__tab-count" data-count="posts">—</span>
        </button>
        <button type="button" class="admin-approvals__tab admin-approvals__tab--indigo" id="approval-tab-courses" role="tab" aria-selected="false" aria-controls="approval-list" data-tab="courses">
          <span class="admin-approvals__tab-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg></span>
          <span class="admin-approvals__tab-label">Khóa học</span>
          <span class="admin-approvals__tab-count" data-count="courses">—</span>
        </button>
        <button type="button" class="admin-approvals__tab admin-approvals__tab--teal" id="approval-tab-achievements" role="tab" aria-selected="false" aria-controls="approval-list" data-tab="achievements">
          <span class="admin-approvals__tab-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg></span>
          <span class="admin-approvals__tab-label">Yêu cầu thành tích</span>
          <span class="admin-approvals__tab-count" data-count="achievements">—</span>
        </button>
      </nav>

      <section class="admin-approvals__list-card" id="approval-alert-zone" aria-live="polite">
        <div class="admin-approvals__list-head">
          <h2 id="list-title">Hồ sơ gia sư</h2>
          <span class="admin-approvals__count" id="list-count">Đang tải…</span>
        </div>
        <div id="approval-alert" hidden></div>
        <div id="approval-list" role="tabpanel" aria-labelledby="approval-tab-teachers"></div>
      </section>
    </div>
  </x-admin-page-shell>
</div>
@include('admin.partials.course-modals')
@include('admin.partials.teacher-modals')
@endsection

@push('scripts')
<script src="{{ asset('js/admin-courses.js') }}?v={{ filemtime(public_path('js/admin-courses.js')) }}"></script>
<script src="{{ asset('js/admin-teacher-review.js') }}?v={{ filemtime(public_path('js/admin-teacher-review.js')) }}"></script>
<script src="{{ asset('js/admin-approvals.js') }}?v={{ filemtime(public_path('js/admin-approvals.js')) }}"></script>
@endpush
