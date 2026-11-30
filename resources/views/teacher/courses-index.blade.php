@extends('layouts.app')
@section('title', 'Khóa dạy của bạn | GiaSuKetNoi — Gia sư')
@section('content')
<div class="container">
  @include('components.flash')

  <div class="page-header">
    <div>
      <h1 class="page-header__title">Khóa dạy của bạn</h1>
    </div>
    <button type="button" class="btn btn--primary" data-open-course-register-modal>+ Đăng ký môn dạy</button>
  </div>

  <div class="grid grid--5" id="courses-grid">
    @forelse($courses as $course)
      @include('partials.teacher-course-card', ['course' => $course])
    @empty
      <div class="card" style="grid-column: 1 / -1; text-align: center; padding: var(--space-12) var(--space-6);">
        <div style="width: 48px; height: 48px; border-radius: var(--radius-full); background: var(--color-brand-50); color: var(--color-brand-600); display: grid; place-items: center; margin: 0 auto var(--space-4);">
          <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1-2.5-2.5Z"/><path d="M6 6h10M6 10h10"/></svg>
        </div>
        <h3 style="font-size: var(--font-size-lg); font-weight: var(--font-weight-bold); margin-bottom: var(--space-2);">Chưa có khóa học nào</h3>
        <p class="text-secondary text-sm" style="margin-bottom: var(--space-6);">Bạn chưa tạo hoặc đăng ký môn dạy nào trên hệ thống.</p>
        <button type="button" class="btn btn--primary" data-open-course-register-modal>Đăng ký môn dạy đầu tiên →</button>
      </div>
    @endforelse
  </div>

  <div class="mt-6">{{ $courses->links() }}</div>
</div>
@endsection
