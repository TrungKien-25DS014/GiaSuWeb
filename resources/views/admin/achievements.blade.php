@extends('layouts.app')
@section('title', 'Bảng thành tích | GiaSuKetNoi — Admin')
@section('body-class', 'admin-achievements-page')
@section('main-class', 'admin-achievements-main')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin-page-shell.css') }}?v={{ filemtime(public_path('css/admin-page-shell.css')) }}">
<link rel="stylesheet" href="{{ asset('css/admin-achievements.css') }}?v={{ filemtime(public_path('css/admin-achievements.css')) }}">
@endpush

@section('content')
@php
  $rows = $leaderboard->getCollection();
  $podium = $rows->filter(fn ($row) => (int) $row->rank <= 3);
  $rest = $rows->reject(fn ($row) => (int) $row->rank <= 3);
  $isTeacherBoard = $activeTab === 'teacher';
  $maxScore = max(1, (int) $stats[$isTeacherBoard ? 'max_cumulative_stars' : 'max_student_achievements']);
  $boardLabel = $isTeacherBoard ? 'Gia sư' : 'Học sinh';
  $emptyText = $isTeacherBoard
    ? 'Chưa có gia sư nào đủ điều kiện xếp hạng.'
    : 'Chưa có học sinh nào có thành tích được duyệt.';
  $scoreOf = fn ($row) => (int) ($row->{$scoreField} ?? 0);
  $nameOf = fn ($row) => $isTeacherBoard ? ($row->user?->full_name ?? 'Gia sư') : $row->full_name;
  $avatarOf = fn ($row) => $isTeacherBoard ? $row->user?->avatar_url : $row->avatar_url;
  $initials = function (?string $name): string {
    $words = array_values(array_filter(preg_split('/\s+/u', trim((string) $name))));
    if (! $words) return '?';
    return mb_strtoupper(mb_substr($words[0], 0, 1).(count($words) > 1 ? mb_substr(end($words), 0, 1) : ''));
  };
  $scoreText = fn ($row) => $isTeacherBoard
    ? ($scoreOf($row) > 0 ? number_format($scoreOf($row)).' sao ★' : 'Chưa có đánh giá')
    : number_format($scoreOf($row)).' thành tích';
@endphp

<div class="admin-achievements">
  @include('components.flash')
  <x-admin-page-shell
    theme="admin-achievements"
    eyebrow="XEM XÉT &amp; NGHIỆM THU"
    title="Bảng thành tích"
    description="Xếp hạng gia sư theo tổng sao tích lũy và học sinh theo thành tích đã được duyệt."
  >
    <x-slot:sidebar-footer>
      <strong>Bảng thành tích</strong>
      <span><i aria-hidden="true"></i>Dữ liệu xếp hạng trực tiếp</span>
    </x-slot:sidebar-footer>

    <x-slot:hero-actions>
      <a href="{{ route('admin.approvals', ['tab' => 'achievements']) }}" class="admin-achievements__hero-button">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
        Yêu cầu chờ duyệt
      </a>
    </x-slot:hero-actions>

    <div class="admin-achievements__dashboard">
      <section class="admin-achievements__summary" aria-label="Thống kê bảng thành tích">
        <article>
          <span class="admin-achievements__stat-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10 12 5 2 10l10 5 10-5Z"/><path d="M6 12.5v4.2c0 1.4 2.7 2.8 6 2.8s6-1.4 6-2.8v-4.2"/></svg>
          </span>
          <strong>{{ number_format($stats['teacher_count']) }}</strong>
          <span>Gia sư trên bảng</span>
        </article>
        <article>
          <span class="admin-achievements__stat-icon admin-achievements__stat-icon--sky" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m12 2 3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1z"/></svg>
          </span>
          <strong>{{ $stats['average_cumulative_stars'] > 0 ? number_format($stats['average_cumulative_stars'], 1) : '—' }}</strong>
          <span>Trung bình sao tích lũy</span>
        </article>
        <article>
          <span class="admin-achievements__stat-icon admin-achievements__stat-icon--indigo" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>
          </span>
          <strong>{{ number_format($stats['student_count']) }}</strong>
          <span>Học sinh trên bảng</span>
        </article>
        <article>
          <span class="admin-achievements__stat-icon admin-achievements__stat-icon--amber" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
          </span>
          <strong>{{ number_format($stats['approved_achievement_count']) }}</strong>
          <span>Thành tích đã duyệt</span>
        </article>
      </section>

      <section class="admin-achievements__board" id="ach-board">
        <header class="admin-achievements__board-head">
          <nav class="admin-achievements__switch" role="tablist" aria-label="Chọn bảng xếp hạng">
            <a href="{{ route('admin.achievements', ['tab' => 'teacher']) }}#ach-board"
               class="admin-achievements__switch-button{{ $isTeacherBoard ? ' is-active' : '' }}"
               role="tab" aria-selected="{{ $isTeacherBoard ? 'true' : 'false' }}" @if($isTeacherBoard) aria-current="page" @endif>
              Gia sư
            </a>
            <a href="{{ route('admin.achievements', ['tab' => 'student']) }}#ach-board"
               class="admin-achievements__switch-button{{ ! $isTeacherBoard ? ' is-active' : '' }}"
               role="tab" aria-selected="{{ ! $isTeacherBoard ? 'true' : 'false' }}" @unless($isTeacherBoard) aria-current="page" @endunless>
              Học sinh
            </a>
          </nav>
          <div class="admin-achievements__board-meta">
            <p>{{ $isTeacherBoard ? 'Xếp hạng theo tổng số sao tích lũy.' : 'Xếp hạng theo số thành tích đã được duyệt.' }}</p>
            <span>{{ number_format($leaderboard->total()) }} {{ mb_strtolower($boardLabel) }}</span>
          </div>
        </header>

        <div class="admin-achievements__panel" role="tabpanel" aria-label="Bảng xếp hạng {{ mb_strtolower($boardLabel) }}">
          @if($rows->isEmpty())
            <div class="admin-achievements__empty">
              <span aria-hidden="true">◎</span>
              <strong>Chưa có dữ liệu xếp hạng</strong>
              <p>{{ $emptyText }}</p>
            </div>
          @else
            @if($podium->isNotEmpty())
              <div class="admin-achievements__podium" aria-label="Nhóm dẫn đầu">
                @foreach($podium as $row)
                  @php
                    $name = $nameOf($row);
                    $avatar = $avatarOf($row);
                    $score = $scoreOf($row);
                    $rank = (int) $row->rank;
                  @endphp
                  <button type="button"
                          class="admin-achievements__podium-card admin-achievements__podium-card--{{ min($rank, 3) }}"
                          data-rank-{{ $activeTab }}="{{ $row->id }}"
                          aria-label="Hạng {{ $rank }}: {{ $name }}, {{ $scoreText($row) }}. Bấm để xem chi tiết">
                    <span class="admin-achievements__rank">Hạng #{{ $rank }}</span>
                    <span class="admin-achievements__avatar">
                      @if($avatar)<img src="{{ $avatar }}" alt="" loading="lazy">@else{{ $initials($name) }}@endif
                    </span>
                    <strong>{{ $name }}</strong>
                    @if($isTeacherBoard && $row->subjects)
                      <span class="admin-achievements__sub">{{ \Illuminate\Support\Str::limit($row->subjects, 42) }}</span>
                    @endif
                    <span class="admin-achievements__score">{{ $scoreText($row) }}</span>
                  </button>
                @endforeach
              </div>
            @endif

            @if($rest->isNotEmpty())
              <h2 class="admin-achievements__list-title">Các vị trí tiếp theo</h2>
              <ol class="admin-achievements__list">
                <li class="admin-achievements__list-heading" aria-hidden="true">
                  <span>Hạng</span><span>{{ $boardLabel }}</span><span>Mức độ</span><span>{{ $isTeacherBoard ? 'Tổng sao' : 'Thành tích' }}</span>
                </li>
                @foreach($rest as $row)
                  @php
                    $name = $nameOf($row);
                    $avatar = $avatarOf($row);
                    $score = $scoreOf($row);
                    $rank = (int) $row->rank;
                    $meterWidth = $score > 0 ? max(4, (int) round($score / $maxScore * 100)) : 0;
                  @endphp
                  <li>
                    <button type="button" class="admin-achievements__row"
                            data-rank-{{ $activeTab }}="{{ $row->id }}"
                            aria-label="Hạng {{ $rank }}: {{ $name }}, {{ $scoreText($row) }}. Bấm để xem chi tiết">
                      <span class="admin-achievements__row-rank">{{ $rank }}</span>
                      <span class="admin-achievements__row-person">
                        <span class="admin-achievements__row-avatar">
                          @if($avatar)<img src="{{ $avatar }}" alt="" loading="lazy">@else{{ $initials($name) }}@endif
                        </span>
                        <span class="admin-achievements__row-copy">
                          <strong>{{ $name }}</strong>
                          @if($isTeacherBoard && $row->subjects)<span>{{ $row->subjects }}</span>@endif
                        </span>
                      </span>
                      <span class="admin-achievements__meter" aria-label="{{ $meterWidth }}%">
                        <i style="width: {{ $meterWidth }}%"></i>
                      </span>
                      <span class="admin-achievements__row-score{{ $score === 0 ? ' is-empty' : '' }}">{{ $scoreText($row) }}</span>
                    </button>
                  </li>
                @endforeach
              </ol>
            @endif

            @if($leaderboard->hasPages())
              <footer class="admin-achievements__pagination">
                <span>Hiển thị {{ number_format($leaderboard->firstItem()) }}–{{ number_format($leaderboard->lastItem()) }} / {{ number_format($leaderboard->total()) }}</span>
                {{ $leaderboard->links() }}
              </footer>
            @endif
          @endif
        </div>
      </section>
    </div>
  </x-admin-page-shell>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/achievements.js') }}?v={{ filemtime(public_path('js/achievements.js')) }}"></script>
@endpush
