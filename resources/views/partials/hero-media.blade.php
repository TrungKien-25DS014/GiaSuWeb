{{-- Nền video/poster cho banner dạng .hero-video (cùng tài nguyên với hero trang chủ: public/videos/hero.*, public/images/hero-poster.png).
     Không có file nào -> không in gì, banner dùng nền gradient dự phòng của CSS. --}}
@php
  $heroMp4 = file_exists(public_path('videos/hero.mp4'));
  $heroWebm = file_exists(public_path('videos/hero.webm'));
  $heroPoster = file_exists(public_path('images/hero-poster.png'));
@endphp
@if($heroMp4 || $heroWebm)
  <video class="hero-video__media" autoplay muted loop playsinline preload="metadata"
         @if($heroPoster) poster="{{ asset('images/hero-poster.png') }}" @endif aria-hidden="true">
    @if($heroWebm)<source src="{{ asset('videos/hero.webm') }}" type="video/webm">@endif
    @if($heroMp4)<source src="{{ asset('videos/hero.mp4') }}" type="video/mp4">@endif
  </video>
@elseif($heroPoster)
  <img class="hero-video__media" src="{{ asset('images/hero-poster.png') }}" alt="" aria-hidden="true">
@endif
