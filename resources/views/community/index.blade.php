@extends('layouts.app')
@section('title', 'Cộng đồng | GiaSuKetNoi')
@section('main-class', 'main-content main-content--community')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/community-ach.css') }}?v={{ filemtime(public_path('css/community-ach.css')) }}">
@endpush
@section('content')
<div class="ui2-page ca-page">
  <div class="ca-stage"><div class="container">
    <header class="cm-hero ca-hero" data-reveal="fade-up">
      <div>
        <span class="ui2-eyebrow">Không gian kết nối</span>
        <h1 class="cm-title">Cộng đồng học tập<i>.</i></h1>
        <p class="cm-lead">Một chút chia sẻ, một nguồn cảm hứng. Cùng nhau tiến bộ mỗi ngày.</p>
      </div>
      @auth
        <a href="#cm-composer-input" class="ui2-btn" data-focus-composer>
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
          Chia sẻ bài viết
        </a>
      @else
        <a href="{{ route('login') }}" class="ui2-btn" data-auth-modal="login">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
          Chia sẻ bài viết
        </a>
      @endauth
    </header>
  </div></div>
  @include('community._feed')
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/community.js') }}"></script>
@endpush
