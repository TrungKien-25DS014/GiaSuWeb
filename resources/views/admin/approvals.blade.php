@extends('layouts.app')
@section('title', 'Duyệt hồ sơ & nội dung | GiaSuKetNoi — Admin')
@section('content')
@include('components.flash')
<div class="container">
      <div class="layout-with-sidebar">
        @include('components.admin-sidebar')

        <div>
          <div class="page-header">
            <div>
              <h1 class="page-header__title">Duyệt hồ sơ &amp; nội dung</h1>
              <p class="page-header__desc">Xét duyệt hồ sơ gia sư, khóa học, bài đăng cộng đồng và các yêu cầu vinh danh thành tích đang chờ.</p>
            </div>
          </div>

          <nav class="tabs__list" aria-label="Chuyển tab duyệt" id="approval-tabs">
            <button class="tabs__tab tabs__tab--active" data-tab="teachers">Hồ sơ gia sư</button>
            <button class="tabs__tab" data-tab="posts">Bài đăng cộng đồng</button>
            <button class="tabs__tab" data-tab="courses">Khóa học</button>
            <button class="tabs__tab" data-tab="achievements">Yêu cầu thành tích</button>
          </nav>

          <section class="tabs__panel tabs__panel--active" id="approval-alert-zone">
            <div id="approval-list"><p class="text-secondary text-sm">Đang tải…</p></div>
          </section>
        </div>
      </div>
    </div>
@include('admin.partials.course-modals')
@include('admin.partials.teacher-modals')
@endsection

@push('scripts')
<script src="{{ asset('js/admin-courses.js') }}"></script>
<script src="{{ asset('js/admin-teacher-review.js') }}"></script>
<script src="{{ asset('js/admin-approvals.js') }}"></script>
@endpush
