{{--
  Hồ sơ gia sư nổi (floating panel) dùng chung cho trang chủ khách, trang chủ học sinh và /tutors.
  - Chỉ 1 panel / trang; JS (public/js/tutor-directory.js) neo nó theo card được bấm. Mobile: bottom sheet. Deep-link ?teacher_id= không có card: hộp thoại giữa màn hình.
  - Dữ liệu lấy từ API công khai có sẵn: GET /api/teachers/{id}, /api/teachers/{id}/reviews, /api/courses/{id}.
  - Bản đồ mini: 1 instance Leaflet duy nhất (khởi tạo lười), chỉ cập nhật marker khi đổi gia sư.
  Nội dung bên trong do public/js/tutor-profile-view.js dựng (dùng chung với khung ở dashboard gia sư).
  Biến: $canEnroll (bool), $isGuest (bool).
--}}
@php
  $tpConfig = [
    'selectedTeacherId' => request()->query('teacher_id'),
    'canEnroll' => (bool) ($canEnroll ?? false),
    'isGuest' => (bool) ($isGuest ?? false),
    'loginUrl' => ($isGuest ?? false) ? route('login') : null,
    'coursesUrl' => ($canEnroll ?? false) ? route('student.courses') : null,
  ];
@endphp
<div class="tp-backdrop" id="tutor-profile-backdrop" hidden></div>
<section class="tp" id="tutor-profile" role="dialog" aria-modal="false" aria-labelledby="tp-title" tabindex="-1" hidden>
  <span class="tp__arrow" aria-hidden="true"></span>
  <button type="button" class="tp__close" data-tp-close aria-label="Đóng hồ sơ">&times;</button>
  <div class="tp__scroll">
    <div id="tp-main"></div>
    <section class="tp-card" id="tp-mapsec" aria-labelledby="tp-map-title" hidden>
      <h4 class="tp-sec__title" id="tp-map-title">Vị trí giảng dạy</h4>
      <div class="tp-map" id="tp-mapwrap" hidden>
        <div class="tp-map__canvas" id="tp-minimap"></div>
        <p class="tp-map__note" id="tp-map-note"></p>
      </div>
      <p class="tp-muted" id="tp-nomap" hidden>Gia sư chưa có thông tin vị trí.</p>
    </section>
  </div>
  {{-- Nút hành động chính (Đăng ký / Đăng nhập để đăng ký / Xem khóa học), dính ở đáy khung; JS điền theo vai trò --}}
  <div class="tp-cta" id="tp-cta" hidden></div>
</section>

@push('styles')
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">
<link rel="stylesheet" href="{{ asset('css/tutor-directory.css') }}">
@endpush

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
<script>window.tutorDirectoryConfig = @json($tpConfig);</script>
<script src="{{ asset('js/tutor-profile-view.js') }}"></script>
<script src="{{ asset('js/tutor-directory.js') }}"></script>
@endpush
