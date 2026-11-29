@extends('layouts.app')
@section('title', $course->subject.' | GiaSuKetNoi — Gia sư')
@section('content')
<div class="container">
  @include('components.flash')

  <div class="page-header">
    <div>
      <p class="text-secondary text-sm" style="margin-bottom:var(--space-2)"><a href="{{ route('teacher.courses.index') }}" class="link-underline">← Khóa dạy của bạn</a></p>
      <h1 class="page-header__title">{{ $course->subject }}</h1>
      <p class="page-header__desc">{{ $course->num_live_sessions }} buổi livestream</p>
    </div>
    <div class="page-header__actions">
      <span class="badge {{ $course->reviewBadge()[0] }}">{{ $course->reviewBadge()[1] }}</span>
    </div>
  </div>

  {{-- Quy trình duyệt: gia sư không tự công khai được; khóa chỉ mở khi Admin duyệt --}}
  @php $rs = $course->reviewState(); @endphp
  @if($rs === 'pending_approval')
    <div class="alert" role="status">
      <span class="alert__icon alert__icon--info" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
      </span>
      <div><p class="alert__title">Khóa học đang chờ Admin duyệt{{ $course->submitted_at ? ' (gửi lúc '.$course->submitted_at->format('d/m/Y H:i').')' : '' }}. Bạn chưa thể chỉnh sửa cho tới khi có kết quả.</p></div>
    </div>
  @elseif($rs === 'rejected')
    <div class="alert" role="alert">
      <span class="alert__icon alert__icon--danger" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
      </span>
      <div>
        <p class="alert__title">Khóa học bị từ chối{{ $course->reviewed_at ? ' lúc '.$course->reviewed_at->format('d/m/Y H:i') : '' }}.</p>
        <p class="text-sm">Lý do: {{ $course->rejection_reason ?: 'Không có ghi chú.' }}</p>
        <p class="text-sm text-secondary">Hãy chỉnh sửa theo góp ý rồi gửi duyệt lại.</p>
        <button type="button" class="btn btn--primary btn--sm" data-submit-course="{{ $course->id }}">Gửi duyệt lại</button>
      </div>
    </div>
  @endif

  {{-- Khu A: học sinh chờ xác nhận (mục 5.2) --}}
  <section class="section" aria-labelledby="pending-heading">
    <h2 class="section__title" id="pending-heading">Chờ xác nhận ({{ $pending->count() }})</h2>
    <div class="table-wrap" style="margin-top:var(--space-4)">
      <table class="table" id="pending-table">
        <thead><tr><th>Học sinh</th><th>Email</th><th></th></tr></thead>
        <tbody>
          @forelse($pending as $e)
            <tr data-enrollment-row="{{ $e->id }}">
              <td>
                <div style="display:flex;align-items:center;gap:var(--space-2)">
                  <img class="avatar avatar--sm" src="{{ $e->student->avatar_url ?: 'https://i.pravatar.cc/64?u='.$e->student->id }}" alt="">
                  {{ $e->student->full_name }}
                </div>
              </td>
              <td>{{ $e->student->email }}</td>
              <td style="text-align:right">
                <button type="button" class="btn btn--primary btn--sm" data-confirm-enrollment="{{ $e->id }}">Xác nhận</button>
                <button type="button" class="btn btn--secondary btn--sm" data-reject-enrollment="{{ $e->id }}">Từ chối</button>
              </td>
            </tr>
          @empty
            <tr><td colspan="3" class="text-secondary text-sm">Không có học sinh nào đang chờ.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>

  {{-- Khu B: đang học / đã hoàn tất --}}
  <section class="section" aria-labelledby="active-heading">
    <h2 class="section__title" id="active-heading">Đang học / Đã hoàn tất ({{ $active->count() }})</h2>
    <div class="table-wrap" style="margin-top:var(--space-4)">
      <table class="table">
        <thead><tr><th>Học sinh</th><th>Email</th><th>Trạng thái</th></tr></thead>
        <tbody>
          @forelse($active as $e)
            <tr>
              <td>
                <div style="display:flex;align-items:center;gap:var(--space-2)">
                  <img class="avatar avatar--sm" src="{{ $e->student->avatar_url ?: 'https://i.pravatar.cc/64?u='.$e->student->id }}" alt="">
                  {{ $e->student->full_name }}
                </div>
              </td>
              <td>{{ $e->student->email }}</td>
              <td><span class="badge {{ $e->status === 'completed' ? 'badge--success' : 'badge--info' }}">{{ $e->status === 'completed' ? 'Hoàn tất' : 'Đang học' }}</span></td>
            </tr>
          @empty
            <tr><td colspan="3" class="text-secondary text-sm">Chưa có học sinh nào đang học.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>

  {{-- Khu C: danh sách buổi live — phân biệt đã live/chưa live, nút Live 3 trạng thái (mục 5.2) --}}
  <section class="section" aria-labelledby="sessions-heading">
    <h2 class="section__title" id="sessions-heading">Các buổi live</h2>
    <ul class="session-list" id="session-list" style="margin-top:var(--space-4)">
      @foreach($course->sessions as $s)
        <li class="card session-row-card" data-session-id="{{ $s->id }}" data-scheduled-at="{{ $s->scheduled_at->toIso8601String() }}" data-status="{{ $s->status }}">
          <div class="card__body" style="display:flex;align-items:center;justify-content:space-between;gap:var(--space-4);flex-wrap:wrap">
            <div>
              <p class="course-card__title" style="margin:0">
                Buổi {{ $s->session_no }}{{ $s->title ? ': '.$s->title : '' }}
                <span class="badge {{ $s->status === 'scheduled' ? 'badge--info' : ($s->status === 'completed' ? 'badge--success' : 'badge--danger') }}">
                  {{ ['scheduled' => 'Chưa live', 'completed' => 'Đã live', 'missed' => 'Bỏ lỡ'][$s->status] ?? $s->status }}
                </span>
              </p>
              <p class="text-secondary text-sm" data-session-time>{{ $s->scheduled_at->format('H:i d/m/Y') }}</p>
            </div>
            <div style="display:flex;gap:var(--space-2);align-items:center">
              @if($s->status === 'scheduled')
                <button type="button" class="btn btn--secondary btn--sm" data-edit-session="{{ $s->id }}">Sửa tên phiên</button>
              @endif
              <button type="button" class="btn btn--primary btn--sm" data-live-btn disabled>—</button>
              @if($s->liveSession?->recording_url)
                <a href="#" class="btn btn--secondary btn--sm" data-view-recording="{{ $s->id }}">Xem lại</a>
              @endif
            </div>
          </div>
          {{-- Vùng video LiveKit (ẩn, chỉ hiện khi gia sư đang live) --}}
          <div class="live-room" data-live-room hidden></div>
        </li>
      @endforeach
    </ul>
  </section>
</div>
@endsection

@push('styles')
<style>
  .session-row-card .card__body { padding: var(--space-4); }
  .live-room { padding: 0 var(--space-4) var(--space-4); }
  .live-room video { width: 100%; max-width: 320px; border-radius: var(--radius-md); background: #000; }
  .live-room__grid { display: flex; flex-wrap: wrap; gap: var(--space-3); }
</style>
@endpush

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/livekit-client/dist/livekit-client.umd.min.js"></script>
<script>window.GS_LIVE_CONFIG = { openBeforeMinutes: null, missedBufferMinutes: null };</script>
<script src="{{ asset('js/live-room.js') }}"></script>
<script src="{{ asset('js/teacher-course-detail.js') }}"></script>
@endpush
