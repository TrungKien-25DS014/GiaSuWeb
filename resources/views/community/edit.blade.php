@extends('layouts.app')
@section('title', 'Sửa bài đăng | GiaSuKetNoi')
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
        <h1 class="cm-title">Sửa bài đăng<i>.</i></h1>
        <p class="cm-lead">Bài đã chỉnh sửa sẽ được Admin duyệt lại trước khi xuất hiện.</p>
      </div>
      <a href="{{ route('community.mine') }}" class="ui2-btn ui2-btn--ghost">← Bài đăng của tôi</a>
    </header>
  </div></div>
  <div class="container ca-body">
    @include('components.flash')
    <form method="POST" action="{{ route('community.posts.update', $post) }}" enctype="multipart/form-data" class="ui2-card cm-edit-form">
      @csrf @method('PATCH')
      <label for="cm-edit-content">Nội dung</label>
      <textarea id="cm-edit-content" name="content" rows="6" maxlength="5000">{{ old('content', $post->content) }}</textarea>
      @error('content')<p class="ach-error" role="alert">{{ $message }}</p>@enderror
      @if($post->attachments->isNotEmpty())
        <fieldset class="cm-edit-attachments">
          <legend>Tệp hiện có — chọn tệp muốn gỡ</legend>
          @foreach($post->attachments as $attachment)
            <label>
              <input type="checkbox" name="remove_attachments[]" value="{{ $attachment->id }}">
              @if($attachment->is_image)
                <img src="{{ $attachment->url }}" alt="" loading="lazy">
              @else
                <span aria-hidden="true">📎</span>
              @endif
              <span>{{ $attachment->original_name }}</span>
            </label>
          @endforeach
        </fieldset>
      @endif
      <label for="cm-edit-files">Thêm ảnh/tài liệu (tối đa 10 tệp tổng, 10 MB/tệp)</label>
      <input id="cm-edit-files" name="attachments[]" type="file" multiple
             accept=".jpg,.jpeg,.png,.webp,.pdf,.docx,.xlsx,.pptx,image/jpeg,image/png,image/webp,application/pdf">
      <div class="cm-attachment-preview" data-attachment-preview aria-live="polite"></div>
      @error('attachments')<p class="ach-error" role="alert">{{ $message }}</p>@enderror
      @error('attachments.*')<p class="ach-error" role="alert">{{ $message }}</p>@enderror
      <div class="cm-edit-form__actions">
        <button type="submit" class="ui2-btn" data-loading-text="Đang lưu…">Lưu thay đổi</button>
        <a href="{{ route('community.mine') }}" class="ui2-btn ui2-btn--ghost">Hủy</a>
      </div>
    </form>
  </div>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/community.js') }}"></script>
@endpush
