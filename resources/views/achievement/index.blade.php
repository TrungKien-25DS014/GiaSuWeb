@extends('layouts.app')
@section('title', 'Bảng thành tích | GiaSuKetNoi')
@section('main-class', 'main-content main-content--ach')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/community-ach.css') }}?v={{ filemtime(public_path('css/community-ach.css')) }}">
@endpush
@section('content')
@php
  /**
   * Dữ liệu do AchievementController chuẩn bị (Top 3 = podium theo hạng thi đấu chuẩn, "17 người tiếp theo (hạng 4 – 20)" = list).
   * Blade chỉ hiển thị, không tự tính hạng và không tạo dữ liệu bù khi thiếu người.
   */
  $initials = function (?string $name): string {
    $words = array_values(array_filter(preg_split('/\s+/u', trim((string) $name))));
    if (! $words) return '?';
    return mb_strtoupper(mb_substr($words[0], 0, 1).(count($words) > 1 ? mb_substr(end($words), 0, 1) : ''));
  };
  $boards = [
    'teacher' => [
      'label' => 'Gia sư',
      'hint' => 'Đang xem bảng xếp hạng gia sư — theo điểm đánh giá trung bình tháng.',
      'podium' => $teacherPodium,
      'list' => $teacherList,
      'empty' => 'Chưa có gia sư nào đủ điều kiện xếp hạng.',
    ],
    'student' => [
      'label' => 'Học sinh',
      'hint' => '',
      'podium' => $studentPodium,
      'list' => $studentList,
      'empty' => 'Chưa có học sinh nào được duyệt thành tích.',
    ],
  ];
  $trophy = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0V4Z"/><path d="M17 5h3v2a3 3 0 0 1-3 3M7 5H4v2a3 3 0 0 0 3 3"/></svg>';
  $chev = '<svg class="ach-row__chev" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>';
  $scoreText = function (string $key, $item): string {
    if ($key === 'teacher') {
      $r = (float) ($item->rating_avg_month ?? 0);
      return $r > 0 ? number_format($r, 1).' ★' : 'Chưa có đánh giá';
    }
    return $item->achievements_count.' thành tích';
  };
  $personOf = fn (string $key, $item) => $key === 'teacher'
    ? ['name' => $item->user?->full_name, 'avatar' => $item->user?->avatar_url, 'sub' => $item->subjects]
    : ['name' => $item->full_name, 'avatar' => $item->avatar_url, 'sub' => null];
@endphp

<div class="ui2-page ca-page">
  {{-- ============ HERO + BỘ LỌC + TOP 3: chung 1 "sân khấu" nền, bộ lọc trong suốt ============ --}}
  <div class="ach-stage">
    <div class="container">
      <header class="ach-hero ca-hero" data-reveal="fade-up">
        <span class="ui2-eyebrow">Ghi nhận nỗ lực</span>
        <h1 class="ach-hero__title">Bảng <span>thành tích</span></h1>
        <p class="ach-hero__lead">Nơi ghi nhận nỗ lực của gia sư và học sinh — xếp hạng công khai, minh bạch với mọi người, kể cả trước khi đăng nhập.</p>
      </header>

      {{-- Bộ lọc nằm NGAY DƯỚI hero, nền trong suốt --}}
      <div class="ach-filter" id="ach-board">
        <div class="ach-switch" role="tablist" aria-label="Chọn bảng xếp hạng">
          @foreach($boards as $key => $b)
            <a href="{{ route('achievements', ['tab' => $key]) }}#ach-board" id="tab-{{ $key }}" class="ach-switch__btn" role="tab"
               aria-selected="{{ $activeTab === $key ? 'true' : 'false' }}" aria-controls="panel-{{ $key }}" data-tab="{{ $key }}" data-hint="{{ $b['hint'] }}">{{ $b['label'] }}</a>
          @endforeach
        </div>
        <p class="ach-filter__hint" id="ach-hint" aria-live="polite">{{ $boards[$activeTab]['hint'] }}</p>
      </div>

      @foreach($boards as $key => $b)
        <section class="ach-panel" id="panel-{{ $key }}" role="tabpanel" aria-labelledby="tab-{{ $key }}" @if($activeTab !== $key) hidden @endif>
          @if($b['podium']->isEmpty())
            <div class="ach-empty"><strong>Chưa có dữ liệu xếp hạng</strong>{{ $b['empty'] }}</div>
          @else
            {{-- ---- Top 3 ---- --}}
            <div class="ach-podium" aria-label="Top 3 {{ mb_strtolower($b['label']) }}">
              @foreach($b['podium'] as $item)
                @php $p = $personOf($key, $item); $slot = min($loop->iteration, 3); @endphp
                <button type="button" class="ach-podium__place ach-podium__place--{{ $slot }}" data-rank-{{ $key }}="{{ $item->id }}"
                        aria-label="Hạng {{ $item->rank }}: {{ $p['name'] }}, {{ $scoreText($key, $item) }}. Bấm để xem chi tiết"
                        data-reveal="fade-up" data-reveal-delay="{{ $loop->index * 110 }}">
                  <span class="ach-podium__badge">{!! $trophy !!} Hạng #{{ $item->rank }}</span>
                  <span class="ach-podium__avatar">
                    @if($p['avatar'])<img src="{{ $p['avatar'] }}" alt="" loading="lazy">@else{{ $initials($p['name']) }}@endif
                  </span>
                  <span class="ach-podium__name">{{ $p['name'] }}</span>
                  @if($p['sub'])<span class="ach-podium__sub">{{ \Illuminate\Support\Str::limit($p['sub'], 36) }}</span>@endif
                  <span class="ach-podium__score">{{ $scoreText($key, $item) }}</span>
                </button>
              @endforeach
            </div>

            {{-- ---- Hạng 4 – 20: hàng ngang sọc xen kẽ ---- --}}
            @if($b['list']->isNotEmpty())
              <h2 class="ach-section-title">Các vị trí tiếp theo</h2>
              <ol class="ach-list" data-reveal="fade-up">
                @foreach($b['list'] as $item)
                  @php $p = $personOf($key, $item); @endphp
                  <li>
                    <button type="button" class="ach-row" data-rank-{{ $key }}="{{ $item->id }}"
                            aria-label="Hạng {{ $item->rank }}: {{ $p['name'] }}, {{ $scoreText($key, $item) }}. Bấm để xem chi tiết">
                      <span class="ach-row__rank">{{ $item->rank }}</span>
                      <span class="ach-row__who">
                        <span class="ach-row__avatar">@if($p['avatar'])<img src="{{ $p['avatar'] }}" alt="" loading="lazy">@else{{ $initials($p['name']) }}@endif</span>
                        <span style="min-width:0">
                          <span class="ach-row__name" style="display:block">{{ $p['name'] }}</span>
                          @if($p['sub'])<span class="text-secondary text-sm" style="display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $p['sub'] }}</span>@endif
                        </span>
                      </span>
                      <span class="ach-row__score">{{ $scoreText($key, $item) }}{!! $chev !!}</span>
                    </button>
                  </li>
                @endforeach
              </ol>
            @endif
          @endif
        </section>
      @endforeach
    </div>
  </div>

</div>
@endsection

@push('scripts')
<script src="{{ asset('js/achievements.js') }}"></script>
@endpush
