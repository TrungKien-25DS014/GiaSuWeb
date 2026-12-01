@extends('layouts.app')
@section('title', 'Cộng đồng | GiaSuKetNoi — Admin')
@section('main-class', 'main-content main-content--community')
@section('body-class', 'admin-community-page')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/community-ach.css') }}?v={{ filemtime(public_path('css/community-ach.css')) }}">
<link rel="stylesheet" href="{{ asset('css/admin-page-shell.css') }}?v={{ filemtime(public_path('css/admin-page-shell.css')) }}">
<link rel="stylesheet" href="{{ asset('css/admin-achievements.css') }}?v={{ filemtime(public_path('css/admin-achievements.css')) }}">
<link rel="stylesheet" href="{{ asset('css/admin-community.css') }}?v={{ filemtime(public_path('css/admin-community.css')) }}">
@endpush
@section('content')
<div class="admin-community">
  <x-admin-page-shell
    theme="admin-community"
    eyebrow="XEM XÉT &amp; NGHIỆM THU"
    title="Cộng đồng học tập"
    description="Theo dõi bài viết đã duyệt, tương tác và chia sẻ cùng cộng đồng."
  >
    <x-slot:heroActions>
      <a href="{{ route('admin.approvals', ['tab' => 'posts']) }}" class="admin-community__hero-button">
        Bài chờ duyệt <strong>{{ $communityStats['pending'] }}</strong>
      </a>
      <a href="#cm-composer-input" class="admin-community__hero-button admin-community__hero-button--gold" data-focus-composer>
        Chia sẻ bài viết
      </a>
    </x-slot:heroActions>
    <div class="admin-community__dashboard">
      <div class="ui2-page ca-page">
        @include('community._feed')
      </div>
    </div>
  </x-admin-page-shell>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/community.js') }}"></script>
@endpush
