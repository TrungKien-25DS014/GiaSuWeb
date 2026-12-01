<section class="admin-config-banner__panel admin-config-banner__banner-panel" id="banners" aria-labelledby="admin-banner-heading">
  @php
    $orderedSlots = $slots;
    if (isset($orderedSlots['home'])) {
      $homeSlot = ['home' => $orderedSlots['home']];
      unset($orderedSlots['home']);
      $orderedSlots = $homeSlot + $orderedSlots;
    }
  @endphp
  @include('components.flash')
  <div class="admin-config-banner__panel-head">
    <h2 id="admin-banner-heading">
      <span class="admin-config-banner__heading-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg>
      </span>
      <span>Banner trang</span>
    </h2>
    <span class="admin-config-banner__chip" id="banner-upload-guidance">1920 × 600 · JPG / PNG / WebP · tối đa {{ $maxKb / 1024 }} MB</span>
  </div>

  <div class="admin-config-banner__banner-grid">
    @foreach($orderedSlots as $slot => $meta)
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
      <article class="admin-config-banner__slot ab-card" id="banner-{{ $slot }}" data-banner-preview-scope>
        <div class="admin-config-banner__slot-head">
          <div>
            <h3 class="admin-config-banner__slot-title">
              {{ $meta['label'] }}
              <a href="{{ route($meta['route']) }}" target="_blank" rel="noopener">Xem trang <span aria-hidden="true">↗</span></a>
            </h3>
          </div>
          <span class="admin-config-banner__status {{ $url ? 'admin-config-banner__status--on' : 'admin-config-banner__status--off' }}">
            {{ $url ? 'Đang dùng ảnh tùy chỉnh' : 'Đang dùng nền mặc định' }}
          </span>
        </div>

        <div class="admin-config-banner__preview pb {{ $url ? '' : 'pb--fallback' }}" data-banner-frame>
          @if($url)
            <img class="pb__img" src="{{ $url }}" alt="Banner hiện tại: {{ $meta['label'] }}" data-banner-current>
          @endif
          <em class="admin-config-banner__preview-label" data-banner-preview-label @if(! $url) hidden @endif>
            {{ $url ? 'Banner hiện tại' : '' }}
          </em>
          @unless($url)
            <span class="admin-config-banner__preview-empty">Chưa có ảnh</span>
          @endunless
        </div>

        @if($banner)
          <p class="admin-config-banner__meta">
            {{ $banner->original_name ?: 'Ảnh' }} · {{ $banner->width }} × {{ $banner->height }} px ·
            {{ number_format($banner->size / 1024, 0, ',', '.') }} KB · cập nhật {{ $banner->updated_at->format('d/m/Y H:i') }}
            @if($banner->updater) · bởi {{ $banner->updater->full_name }}@endif
          </p>
        @endif

        <form method="POST" action="{{ route('admin.banners.update', $slot) }}" enctype="multipart/form-data"
          class="admin-config-banner__upload" data-banner-form data-banner-requires-image data-max-bytes="{{ $maxKb * 1024 }}">
          @csrf
          <label class="admin-config-banner__file-picker" for="banner-file-{{ $slot }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5m-7 7 7-7 7 7"/><path d="M5 19h14"/></svg>
            <span>Chọn ảnh mới</span>
            <input type="file" id="banner-file-{{ $slot }}" name="image" accept="image/jpeg,image/png,image/webp"
              class="@if($bag->has('image')) form-input--error @endif" required data-banner-input
              aria-describedby="banner-upload-guidance banner-error-{{ $slot }}">
          </label>
          <p class="admin-config-banner__error" id="banner-error-{{ $slot }}" role="alert" data-banner-error @if(! $bag->has('image')) hidden @endif>{{ $bag->first('image') }}</p>
          <div class="admin-config-banner__actions">
            <button type="submit" class="btn btn--primary admin-config-banner__action-button" data-banner-submit disabled>
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2Z"/><path d="M17 21v-8H7v8M7 3v5h8"/></svg>
              Lưu banner
            </button>
          </div>
        </form>

        @if($banner)
          <form method="POST" action="{{ route('admin.banners.destroy', $slot) }}" class="admin-config-banner__remove"
            onsubmit="return confirm('Gỡ banner này? Trang sẽ quay về nền mặc định.')">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn--outline btn--sm">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18m-2 0-.9 14H5.9L5 6m4 0V4h6v2m-5 4v6m4-6v6"/></svg>
              Gỡ banner, dùng nền mặc định
            </button>
          </form>
        @endif
      </article>
    @endforeach
  </div>
</section>
