@extends('layouts.app')
@section('title', 'Cấu hình & Banner | GiaSuKetNoi — Admin')
@section('body-class', 'admin-config-banner-page')
@section('main-class', 'admin-config-banner-main')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin-page-shell.css') }}?v={{ filemtime(public_path('css/admin-page-shell.css')) }}">
<link rel="stylesheet" href="{{ asset('css/admin-config-banner.css') }}?v={{ filemtime(public_path('css/admin-config-banner.css')) }}">
<link rel="stylesheet" href="{{ asset('css/banner.css') }}?v={{ filemtime(public_path('css/banner.css')) }}">
@endpush
@section('content')
<div class="admin-config-banner">
  <x-admin-page-shell
    theme="admin-config-banner"
    eyebrow="QUẢN LÝ HỆ THỐNG"
    title="Cấu hình &amp; Banner"
    description=""
  >
    <x-slot:heroActions>
      <nav class="admin-config-banner__jump" aria-label="Điều hướng nhanh">
        <a class="admin-config-banner__jump-link" href="#system-parameters">
          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.6 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33 1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
          Tham số
        </a>
        <a class="admin-config-banner__jump-link" href="#banners">
          <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg>
          Banner
        </a>
      </nav>
    </x-slot:heroActions>

    <div class="admin-config-banner__body">
      <section class="admin-config-banner__panel" id="system-parameters" aria-labelledby="system-parameters-heading">
        <div class="admin-config-banner__panel-head">
          <h2 id="system-parameters-heading">
            <span class="admin-config-banner__heading-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.6 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33 1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
            </span>
            <span id="system-parameters-heading">Tham số hệ thống</span>
          </h2>
          <button class="btn btn--primary admin-config-banner__save" id="btn-save-config" type="button" disabled>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2Z"/><path d="M17 21v-8H7v8M7 3v5h8"/></svg>
            <span data-save-label>Lưu thay đổi</span>
          </button>
        </div>
        <div id="config-alert-zone" class="admin-config-banner__alert" role="status" aria-live="polite"></div>
        <div class="admin-config-banner__params" id="editable-config-grid" aria-busy="true">
          <p class="admin-config-banner__loading">Đang tải tham số hệ thống…</p>
        </div>
      </section>
      @include('admin.partials.banner-management')
    </div>
  </x-admin-page-shell>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/admin-config.js') }}"></script>
<script src="{{ asset('js/admin-banners.js') }}"></script>
@endpush
