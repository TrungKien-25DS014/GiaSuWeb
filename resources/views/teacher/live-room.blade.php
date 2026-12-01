@extends('layouts.app')
@section('title', 'Phòng live | '.$course->subject)
@section('main-class', 'main-content teacher-live-main')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="{{ asset('css/teacher-live-room.css') }}?v={{ filemtime(public_path('css/teacher-live-room.css')) }}">
@endpush

@section('content')
<div class="teacher-live" id="teacher-live-room" data-live-role="teacher">
  <a class="teacher-live__back" href="{{ route('teacher.courses.show', ['course' => $course->id]) }}">← Quay lại khóa học</a>

  <header class="teacher-live__header">
    <div>
      <span class="teacher-live__eyebrow">PHÒNG LIVE</span>
      <h1>Buổi {{ $session->session_no }}{{ $session->title ? ' · '.$session->title : '' }}</h1>
      <p>{{ $course->subject }} · {{ $session->scheduled_at->format('H:i') }} · {{ $session->scheduled_at->locale('vi')->translatedFormat('l, d/m/Y') }}</p>
    </div>
    <button type="button" class="teacher-live__materials-button" data-live-materials aria-label="Mở tài liệu buổi học">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V4m0 0L8 8m4-4 4 4M5 17v4h14v-4"/></svg>
      <span>Tải tài liệu lên</span>
      <span class="teacher-live__materials-count" data-material-count hidden>0</span>
    </button>
    <input
      type="file"
      data-upload-fallback
      accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.png,.jpg,.jpeg,.zip"
      multiple
      hidden
      aria-label="Chọn tài liệu để tải lên"
    >
  </header>
  <p class="teacher-live__upload-status" data-upload-status role="status" hidden></p>

  <div class="teacher-live__error" data-live-error role="alert" hidden>
    <span data-live-error-message></span>
    <button type="button" class="teacher-live__button" data-live-retry hidden>Thử kết nối lại</button>
  </div>

  <section class="teacher-live__stage" aria-label="Phòng học trực tuyến">
    <div class="teacher-live__room live-room" data-live-room>
      <p class="teacher-live__preparing" role="status">Đang kết nối…</p>
    </div>
  </section>
</div>
@endsection

@push('scripts')
<script>window.GS_TEACHER_LIVE = {
  sessionId: @json($session->id),
  courseName: @json($course->subject),
  sessionName: @json('Buổi '.$session->session_no.($session->title ? ' · '.$session->title : '')),
  courseUrl: @json(route('teacher.courses.show', ['course' => $course->id])),
  userName: @json(auth()->user()->full_name),
  avatarUrl: @json(auth()->user()->avatar_url)
};</script>
<script src="https://cdn.jsdelivr.net/npm/livekit-client/dist/livekit-client.umd.min.js"></script>
<script src="{{ asset('js/live-room.js') }}?v={{ filemtime(public_path('js/live-room.js')) }}"></script>
<script src="{{ asset('js/teacher-live-room.js') }}?v={{ filemtime(public_path('js/teacher-live-room.js')) }}"></script>
@endpush
