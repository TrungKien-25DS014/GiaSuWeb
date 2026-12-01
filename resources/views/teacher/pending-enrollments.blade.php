@extends('layouts.app')
@section('title', 'Đơn chờ xác nhận | GiaSuKetNoi — Gia sư')
@section('main-class', 'main-content th-main')
@section('body-class', 'page-wide body--teacher')
@section('content')
<div class="container th-orders-page">
  <header class="th-orders-page__head">
    <div>
      <p class="th-section__subtitle">Yêu cầu đăng ký khóa học</p>
      <h1 class="th-section__title">Đơn chờ xác nhận</h1>
    </div>
    <a class="th-btn th-btn--ghost" href="{{ route('teacher.dashboard') }}">Về trang chủ</a>
  </header>

  <section class="th-section" aria-label="Danh sách đơn chờ xác nhận" data-pending-orders data-pending-total="{{ $pendingOrders->total() }}">
    <div class="th-empty" data-pending-orders-empty @if($pendingOrders->isNotEmpty()) hidden @endif>
      <p class="th-empty__text">Chưa có đơn nào cần xác nhận</p>
    </div>
    @if($pendingOrders->isNotEmpty())
      <ul class="th-grid th-grid--orders" data-pending-order-list>
        @foreach($pendingOrders as $enrollment)
          @include('partials.teacher-pending-enrollment-card', ['enrollment' => $enrollment])
        @endforeach
      </ul>
      <div class="th-orders-page__pagination">{{ $pendingOrders->links() }}</div>
    @endif
  </section>
</div>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/page-wide.css') }}?v={{ filemtime(public_path('css/page-wide.css')) }}">
<link rel="stylesheet" href="{{ asset('css/teacher-home.css') }}?v={{ filemtime(public_path('css/teacher-home.css')) }}">
@endpush
