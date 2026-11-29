@extends('layouts.app')
@section('title', 'Cấu hình hệ thống | GiaSuKetNoi — Admin')
@section('content')
@include('components.flash')
<div class="container">
      <div class="layout-with-sidebar">
        @include('components.admin-sidebar')

        <div>
          <div class="page-header">
            <div>
              <h1 class="page-header__title">Cấu hình tham số hệ thống</h1>
              <p class="page-header__desc">Các tham số ảnh hưởng đến buổi live hợp lệ, nghỉ ngang và khóa tài khoản theo rating.</p>
            </div>
            <div class="page-header__actions">
              <button class="btn btn--primary" id="btn-save-config">Lưu thay đổi</button>
            </div>
          </div>

          <div id="config-alert-zone"></div>

          <section class="section section--flush">
            <h2 class="section__title">Tham số có thể cấu hình</h2>
            <p class="section__subtitle">Ảnh hưởng trực tiếp đến nghỉ ngang, buổi live hợp lệ và khóa tài khoản theo rating.</p>
            <div class="grid grid--3 mt-4" id="editable-config-grid">
              <p class="text-secondary text-sm">Đang tải…</p>
            </div>
          </section>
        </div>
      </div>
    </div>
@endsection

@push('scripts')
<script src="{{ asset('js/admin-config.js') }}"></script>
@endpush
