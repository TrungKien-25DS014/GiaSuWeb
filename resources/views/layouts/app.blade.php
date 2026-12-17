<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="referrer" content="strict-origin-when-cross-origin">
<title>@yield('title', 'GiaSuKetNoi | Học trực tuyến & Kết nối gia sư')</title>
<link rel="stylesheet" href="{{ asset('css/design-tokens.css') }}">
<link rel="stylesheet" href="{{ asset('css/components.css') }}?v={{ filemtime(public_path('css/components.css')) }}">
@auth
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600&family=Cormorant+Garamond:wght@600;700&display=swap">
<link rel="stylesheet" href="{{ asset('css/profile-modal.css') }}?v={{ filemtime(public_path('css/profile-modal.css')) }}">
@if(auth()->user()->role === 'teacher')
<link rel="stylesheet" href="{{ asset('css/course-register-modal.css') }}?v={{ filemtime(public_path('css/course-register-modal.css')) }}">
@endif
@endauth
@auth @if(auth()->user()->role === 'admin')<link rel="stylesheet" href="{{ asset('css/admin-extra.css') }}">@endif @endauth
@stack('styles')
{{-- Scroll-reveal: bật class sớm để không nháy nội dung; nếu public/js/reveal.js không chạy được thì sau 4s tự hiện hết. --}}
<script>document.documentElement.classList.add('has-reveal');window.__gsRevealFailsafe=setTimeout(function(){document.documentElement.classList.add('reveal-failsafe')},4000);</script>
</head>
<body class="@yield('body-class')">

  @include('components.navbar')
  {{-- Thanh menu Admin cho các trang dùng chung (Thành tích, Cộng đồng, Trang chủ...); các trang /admin/* dùng sidebar riêng --}}
  @unless(request()->routeIs('admin.*'))
    @include('components.admin-bar')
  @endunless

  <main class="@yield('main-class', 'main-content')">
    @yield('content')
  </main>

  @include('components.footer')

  @unless(request()->routeIs('login', 'register'))
    @include('components.auth-modal')
  @endunless
  @include('components.legal-modal')
  @include('components.detail-modal')
  @auth
    @include('components.profile-modal')
    @if(auth()->user()->role === 'teacher')
      @include('components.course-register-modal')
    @endif
  @endauth

  @php
    $gsUser = auth()->user();
    $gsRole = $gsUser?->role;
    $gsZero = '00000000-0000-0000-0000-000000000000';
    $gsConfig = [
      'API_BASE_URL' => url('/api'),
      'CSRF_TOKEN' => csrf_token(),
      'LOGIN_URL' => route('login'),
      'REGISTER_URL' => route('register'),
      'ROUTES' => [
        'home' => route('home'),
        'teacherMap' => route('home').'#teacher-map',
        'teacherDashboard' => $gsRole === 'teacher' ? route('teacher.dashboard') : null,
        'teacherCoursesIndex' => $gsRole === 'teacher' ? route('teacher.courses.index') : null,
        'adminApprovals' => $gsRole === 'admin' ? route('admin.approvals') : null,
        'adminMonitor' => $gsRole === 'admin' ? route('admin.monitor') : null,
        'community' => route('community'),
        'achievements' => route('achievements'),
        'studentDashboard' => $gsRole === 'student' ? route('student.dashboard') : null,
        'studentCourses' => $gsRole === 'student' ? route('student.courses') : null,
      ],
      // URL mẫu có placeholder {id} để JS ghép UUID do server cấp
      'URL_TEMPLATES' => [
        'studentCourse' => $gsRole === 'student' ? str_replace($gsZero, '{id}', route('student.courses.show', ['enrollment' => $gsZero])) : null,
        'teacherCourse' => $gsRole === 'teacher' ? str_replace($gsZero, '{id}', route('teacher.courses.show', ['course' => $gsZero])) : null,
      ],
    ];
  @endphp
  {{-- Cấu hình cho JavaScript phía trình duyệt (thay cho config.js cũ có API_BASE_URL cứng) --}}
  <script>window.GS_CONFIG = @json($gsConfig);</script>
  <script src="{{ asset('js/api.js') }}"></script>
  <script src="{{ asset('js/ui.js') }}"></script>
  <script src="{{ asset('js/teacher-register-fields.js') }}"></script>
  <script src="{{ asset('js/auth-modal.js') }}"></script>
  <script src="{{ asset('js/legal-modal.js') }}"></script>
  <script src="{{ asset('js/detail-modal.js') }}"></script>
  <script src="{{ asset('js/navbar.js') }}?v={{ filemtime(public_path('js/navbar.js')) }}"></script>
  <script src="{{ asset('js/reveal.js') }}"></script>
  @auth
    <script src="{{ asset('js/presence.js') }}"></script>
    <script src="{{ asset('js/profile-modal.js') }}?v={{ filemtime(public_path('js/profile-modal.js')) }}"></script>
    @if(auth()->user()->role === 'student')
      <script src="{{ asset('js/enroll.js') }}"></script>
    @endif
    @if(auth()->user()->role === 'teacher')
      <script src="{{ asset('js/teacher-profile.js') }}"></script>
      <script src="{{ asset('js/course-register-modal.js') }}?v={{ filemtime(public_path('js/course-register-modal.js')) }}"></script>
      <script src="{{ asset('js/teacher-enrollment-actions.js') }}"></script>
    @endif
  @endauth
  @stack('scripts')
</body>
</html>
