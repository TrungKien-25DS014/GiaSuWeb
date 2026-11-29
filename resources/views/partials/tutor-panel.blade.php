{{-- Khung thông tin gia sư dạng nổi (floating panel / bottom sheet trên mobile), mở khi bấm card gia sư.
     Nội dung do public/js/tutor-panel.js dựng từ các API công khai có sẵn:
       GET /api/teachers/{id}, GET /api/teachers/{id}/reviews, GET /api/courses?teacher_id=
     Biến truyền vào: $viewer = ['role' => ?string, 'ownTeacherId' => ?string]. Dùng được nhiều lần, chỉ include 1 lần mỗi trang. --}}
@php
  $panelConfig = [
    'role' => $viewer['role'] ?? null,
    'ownTeacherId' => $viewer['ownTeacherId'] ?? null,
    'loginUrl' => route('login'),
    'myCoursesUrl' => ($viewer['role'] ?? null) === 'teacher' ? route('teacher.courses.index') : null,
  ];
@endphp
<div class="tp-overlay" id="tutor-panel-overlay" hidden>
  <section class="tp" id="tutor-panel" role="dialog" aria-modal="true" aria-labelledby="tp-title" tabindex="-1">
    <button type="button" class="tp__close" data-tp-close aria-label="Đóng khung thông tin gia sư">
      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
    </button>
    <div class="tp__scroll" id="tp-body"></div>
    <div class="tp-cta" id="tp-cta" hidden></div>
  </section>
</div>

@push('styles')
<link rel="stylesheet" href="{{ asset('css/tutor-directory.css') }}">
@endpush

@push('scripts')
<script>window.TutorPanelConfig = @json($panelConfig);</script>
<script src="{{ asset('js/tutor-profile-view.js') }}"></script>
<script src="{{ asset('js/tutor-panel.js') }}"></script>
@endpush
