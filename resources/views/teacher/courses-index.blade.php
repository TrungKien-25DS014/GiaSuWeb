@extends('layouts.app')
@section('title', 'Khóa dạy của bạn | GiaSuKetNoi — Gia sư')
@section('main-class', 'main-content teacher-courses-main')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/teacher-courses.css') }}?v={{ filemtime(public_path('css/teacher-courses.css')) }}">
@endpush

@section('content')
<div class="teacher-courses" data-teacher-courses data-pending-total="{{ $pendingEnrollmentsTotal }}">
  @include('components.flash')

  <header class="teacher-courses__hero">
    <div>
      <span class="teacher-courses__eyebrow">Không gian giảng dạy</span>
      <h1>Khóa dạy của bạn</h1>
      <p>Theo dõi lớp học, tiến độ buổi dạy và yêu cầu tham gia của học viên.</p>
    </div>
    <button type="button" class="teacher-courses__create" data-open-course-register-modal>
      <span aria-hidden="true">＋</span> Đăng ký môn dạy
    </button>
  </header>

  @if($pendingEnrollmentsTotal > 0)
    <aside class="teacher-courses__notice" data-pending-overview role="status">
      <span class="teacher-courses__notice-icon" aria-hidden="true">✦</span>
      <span><strong data-pending-overview-count>{{ $pendingEnrollmentsTotal }} đơn chờ xác nhận</strong><small>Kiểm tra yêu cầu tham gia và phản hồi học viên.</small></span>
      <button type="button" data-filter-pending> Xem đơn <span aria-hidden="true">→</span></button>
    </aside>
  @endif

  <div class="teacher-courses__toolbar">
    <nav class="teacher-courses__tabs" aria-label="Lọc khóa học">
      @foreach([
        'all' => ['Tất cả', $courseCounts['all']],
        'published' => ['Đang mở', $courseCounts['published']],
        'pending_approval' => ['Chờ duyệt', $courseCounts['pending_approval']],
        'closed' => ['Đã đóng', $courseCounts['closed']],
      ] as $state => [$label, $count])
        <button type="button" class="teacher-courses__tab{{ $state === 'all' ? ' is-active' : '' }}" data-course-filter="{{ $state }}" aria-pressed="{{ $state === 'all' ? 'true' : 'false' }}">
          {{ $label }} <span>{{ $count }}</span>
        </button>
      @endforeach
    </nav>

    <label class="teacher-courses__search">
      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
      <span class="sr-only">Tìm khóa học</span>
      <input type="search" placeholder="Tìm khóa học..." autocomplete="off" data-course-search>
    </label>
  </div>

  <div class="teacher-courses__grid" data-course-grid>
    @forelse($courses as $course)
      @include('partials.teacher-course-management-card', ['course' => $course])
    @empty
      <section class="teacher-courses__empty">
        <span class="teacher-courses__empty-icon" aria-hidden="true">✦</span>
        <h2>Chưa có khóa học nào</h2>
        <p>Bạn chưa tạo hoặc đăng ký môn dạy nào trên hệ thống.</p>
        <button type="button" class="teacher-courses__create" data-open-course-register-modal>Đăng ký môn dạy đầu tiên</button>
      </section>
    @endforelse
    <section class="teacher-courses__empty teacher-courses__empty--filtered" data-course-filter-empty hidden>
      <span class="teacher-courses__empty-icon" aria-hidden="true">⌕</span>
      <h2>Không tìm thấy khóa học phù hợp</h2>
      <p>Thử đổi trạng thái hoặc từ khóa tìm kiếm.</p>
    </section>
  </div>

  @if($courses->hasPages())
    <nav class="teacher-courses__pagination" aria-label="Phân trang khóa học">{{ $courses->links() }}</nav>
  @endif
</div>
@endsection

@push('scripts')
  <script src="{{ asset('js/teacher-courses.js') }}?v={{ filemtime(public_path('js/teacher-courses.js')) }}"></script>
@endpush
