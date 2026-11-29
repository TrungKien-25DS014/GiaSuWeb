@extends('layouts.app')
@section('title', 'Quản lý banner | GiaSuKetNoi — Admin')
@section('content')
@include('components.flash')
<div class="container">
  <div class="layout-with-sidebar">
    @include('components.admin-sidebar')

    <div>
      <div class="page-header">
        <div>
          <h1 class="page-header__title">Quản lý banner</h1>
          <p class="page-header__desc">Quản lý banner cho từng trang. Mỗi vị trí độc lập; riêng Trang chủ cho phép nhiều banner (bật/tắt, sắp xếp, liên kết). Áp dụng ngay sau khi lưu.</p>
        </div>
      </div>

      <p class="text-secondary text-sm" style="margin-bottom:var(--space-6)">
        Ảnh khuyến nghị <strong>1920 × 600 px</strong> (tỉ lệ 16:5), JPG / PNG / WebP, tối đa {{ $maxKb / 1024 }} MB. Khi tỉ lệ khác, ảnh được cắt ở giữa để không bị méo; hãy đặt nội dung quan trọng ở vùng trung tâm.
      </p>

      <div class="ab-list">
        @foreach($slots as $slot => $meta)
          @php
            $isMulti = \App\Models\SiteBanner::isMultiple($slot);
            $list = $banners->get($slot, collect());
            $banner = $isMulti ? null : $list->first();
            $bag = $errors->getBag($slot);
            $url = $banner?->url();
          @endphp
          @if($isMulti)
            @include('admin.partials.banner-multi', ['slot' => $slot, 'meta' => $meta, 'list' => $list, 'maxKb' => $maxKb])
            @continue
          @endif
          <article class="card ab-card" id="banner-{{ $slot }}">
            <div class="card__body">
              <div class="ab-card__head">
                <div>
                  <h2 class="ab-card__title">{{ $meta['label'] }}</h2>
                  <p class="text-secondary text-sm">{{ $meta['description'] }}
                    <a class="link-underline" href="{{ route($meta['route']) }}" target="_blank" rel="noopener">Xem trang ↗</a></p>
                </div>
                <span class="badge {{ $url ? 'badge--success' : 'badge--warning' }}">{{ $url ? 'Đang dùng ảnh tùy chỉnh' : 'Chưa cấu hình (dùng nền mặc định)' }}</span>
              </div>

              <div class="ab-preview" data-banner-preview-wrap>
                <p class="ab-preview__label" data-banner-preview-label>{{ $url ? 'Banner hiện tại' : 'Chưa có banner' }}</p>
                <div class="pb {{ $url ? '' : 'pb--fallback' }} ab-preview__frame" data-banner-frame>
                  @if($url)<img class="pb__img" src="{{ $url }}" alt="Banner hiện tại: {{ $meta['label'] }}" data-banner-current>@endif
                </div>
                @if($banner)
                  <p class="text-tertiary text-sm" data-banner-meta>
                    {{ $banner->original_name ?: 'Ảnh' }} · {{ $banner->width }}×{{ $banner->height }} px · {{ number_format($banner->size / 1024, 0, ',', '.') }} KB
                    · cập nhật {{ $banner->updated_at->format('d/m/Y H:i') }}@if($banner->updater) bởi {{ $banner->updater->full_name }}@endif
                  </p>
                @endif
              </div>

              <form method="POST" action="{{ route('admin.banners.update', $slot) }}" enctype="multipart/form-data" class="ab-form" data-banner-form data-max-bytes="{{ $maxKb * 1024 }}">
                @csrf
                <label class="form-label" for="banner-file-{{ $slot }}">Chọn ảnh mới</label>
                <input type="file" id="banner-file-{{ $slot }}" name="image" accept="image/jpeg,image/png,image/webp" class="form-input @if($bag->has('image')) form-input--error @endif" required data-banner-input aria-describedby="banner-help-{{ $slot }}">
                <p class="text-tertiary text-sm" id="banner-help-{{ $slot }}">Xem trước hiển thị ngay khi chọn ảnh; chỉ áp dụng khi bạn bấm "Lưu banner".</p>
                <p class="ab-error" role="alert" data-banner-error @if(! $bag->has('image')) hidden @endif>{{ $bag->first('image') }}</p>
                <div class="ab-actions">
                  <button type="submit" class="btn btn--primary" data-banner-submit disabled>Lưu banner</button>
                </div>
              </form>

              @if($banner)
                <form method="POST" action="{{ route('admin.banners.destroy', $slot) }}" class="ab-remove" onsubmit="return confirm('Gỡ banner này? Trang sẽ quay về nền mặc định.')">
                  @csrf @method('DELETE')
                  <button type="submit" class="btn btn--outline btn--sm">Gỡ banner (dùng nền mặc định)</button>
                </form>
              @endif
            </div>
          </article>
        @endforeach
      </div>
    </div>
  </div>
</div>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/banner.css') }}">
@endpush
@push('scripts')
<script src="{{ asset('js/admin-banners.js') }}"></script>
@endpush
