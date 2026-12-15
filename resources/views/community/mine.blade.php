@extends('layouts.app')
@section('title', 'Bài đăng của tôi | GiaSuKetNoi')
@section('main-class', 'main-content main-content--community')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/community-ach.css') }}?v={{ filemtime(public_path('css/community-ach.css')) }}">
@endpush
@section('content')
<div class="ui2-page ca-page">
  <div class="ca-stage"><div class="container">
    <header class="cm-hero ca-hero">
      <div>
        <span class="ui2-eyebrow">Cộng đồng học tập</span>
        <h1 class="cm-title">Bài đăng của tôi<i>.</i></h1>
        <p class="cm-lead">Theo dõi trạng thái duyệt, cập nhật hoặc xóa bài viết của bạn.</p>
      </div>
      <a href="{{ route('community') }}" class="ui2-btn ui2-btn--ghost">← Quay lại cộng đồng</a>
    </header>
  </div></div>
  <div class="container ca-body">
    @include('components.flash')
    <div class="cm-owned-list">
      @forelse($posts as $post)
        <article class="ui2-card cm-owned-card">
          <div class="cm-owned-card__body">
            <span class="badge {{ ['approved' => 'badge--success', 'pending' => 'badge--warning', 'rejected' => 'badge--danger'][$post->status] ?? 'badge--info' }}">
              {{ ['approved' => 'Đã duyệt', 'pending' => 'Chờ duyệt', 'rejected' => 'Bị từ chối'][$post->status] ?? $post->status }}
            </span>
            <p>{{ $post->content ?: 'Bài đăng kèm tệp' }}</p>
            @if($post->attachments->isNotEmpty())
              <span class="text-secondary text-sm">{{ $post->attachments->count() }} tệp đính kèm</span>
            @endif
            <time class="text-secondary text-sm" datetime="{{ $post->created_at->toIso8601String() }}">{{ $post->created_at->format('d/m/Y H:i') }}</time>
          </div>
          <div class="cm-owned-card__actions">
            <a class="ui2-btn ui2-btn--ghost" href="{{ route('community.posts.edit', $post) }}">Sửa</a>
            <form method="POST" action="{{ route('community.posts.destroy', $post) }}" onsubmit="return confirm('Xóa bài đăng này?')">
              @csrf @method('DELETE')
              <button type="submit" class="ui2-btn ui2-btn--ghost cm-danger-button">Xóa</button>
            </form>
          </div>
        </article>
      @empty
        <div class="ui2-card cm-empty"><strong>Bạn chưa đăng bài nào</strong>Chia sẻ điều bạn vừa học được với cộng đồng.</div>
      @endforelse
    </div>
    @if($posts->hasPages())
      <nav class="cm-pager flex-between" aria-label="Phân trang bài đăng của tôi">
        @if($posts->onFirstPage())<span></span>@else<a class="ui2-btn ui2-btn--ghost" href="{{ $posts->previousPageUrl() }}">← Mới hơn</a>@endif
        <span class="text-secondary text-sm">Trang {{ $posts->currentPage() }}/{{ $posts->lastPage() }}</span>
        @if($posts->hasMorePages())<a class="ui2-btn ui2-btn--ghost" href="{{ $posts->nextPageUrl() }}">Cũ hơn →</a>@else<span></span>@endif
      </nav>
    @endif
  </div>
</div>
@endsection
