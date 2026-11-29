@extends('layouts.app')
@section('title', $title.' | GiaSuWeb')
@section('main-class', 'main-content main-content--auth')
@section('content')
<div class="container">
  <article class="card legal-page">
    <div class="card__body">
      <nav class="legal-page__switch" aria-label="Văn bản pháp lý">
        <a href="{{ route('legal.terms') }}" class="link-underline" @if($doc === 'terms') aria-current="page" @endif>Điều khoản dịch vụ</a>
        <a href="{{ route('legal.privacy') }}" class="link-underline" @if($doc === 'privacy') aria-current="page" @endif>Chính sách bảo mật</a>
      </nav>
      <h1 class="auth-card__title">{{ $title }}</h1>
      <div class="legal-doc">
        @include("legal.partials.$doc-content")
      </div>
      <p class="auth-switch"><a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('home') }}" class="link-underline">Quay lại</a></p>
    </div>
  </article>
</div>
@endsection
