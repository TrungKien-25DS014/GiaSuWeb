{{-- Slot nhiều banner (trang chủ). Biến: $slot, $meta, $list (Collection<SiteBanner>), $maxKb --}}
@php
  $max = \App\Models\SiteBanner::MAX_PER_MULTI_SLOT;
  $newBag = $errors->getBag('new-'.$slot);
  $activeCount = $list->where('is_active', true)->count();
@endphp
<article class="admin-config-banner__slot admin-config-banner__slot--wide" id="banner-{{ $slot }}">
  <div class="admin-config-banner__slot-head admin-config-banner__home-head">
    <div>
      <h3 class="admin-config-banner__slot-title">
        {{ $meta['label'] }}
        <a href="{{ route($meta['route']) }}" target="_blank" rel="noopener">Xem trang <span aria-hidden="true">↗</span></a>
      </h3>
    </div>
    <div class="admin-config-banner__home-summary">
      <span class="admin-config-banner__chip">{{ $list->count() }}/{{ $max }} banner</span>
      <span class="admin-config-banner__status {{ $activeCount ? 'admin-config-banner__status--on' : 'admin-config-banner__status--off' }}">
        {{ $activeCount }} đang bật
      </span>
    </div>
  </div>

  <div class="admin-config-banner__items">
    @foreach($list as $b)
      @php
        $bag = $errors->getBag('item-'.$b->id);
        $url = $b->url();
      @endphp
      <article class="admin-config-banner__item {{ $b->is_active ? '' : 'admin-config-banner__item--off' }}"
        id="banner-item-{{ $b->id }}" data-banner-preview-scope>
        <div class="admin-config-banner__item-head">
          <div class="admin-config-banner__item-state">
            <span class="admin-config-banner__item-number">#{{ $loop->iteration }}</span>
            <span class="admin-config-banner__status {{ $b->is_active ? 'admin-config-banner__status--on' : 'admin-config-banner__status--muted' }}">
              {{ $b->is_active ? 'Đang hiển thị' : 'Đang tắt' }}
            </span>
          </div>
          <form method="POST" action="{{ route('admin.banners.items.toggle', $b) }}" class="admin-config-banner__toggle-form">
            @csrf @method('PATCH')
            <label class="admin-config-banner__switch">
              <input type="checkbox" @checked($b->is_active) data-banner-toggle aria-label="{{ $b->is_active ? 'Tắt' : 'Bật' }} banner {{ $b->title ?: $loop->iteration }}">
              <span class="admin-config-banner__switch-track" aria-hidden="true"></span>
              <span>Hiển thị</span>
            </label>
            <button type="submit" class="admin-config-banner__visually-hidden">Cập nhật trạng thái banner</button>
          </form>
        </div>

        <div class="admin-config-banner__preview {{ $url ? '' : 'admin-config-banner__preview--empty' }}" data-banner-frame>
          @if($url)
            <img src="{{ $url }}" alt="Banner trang chủ {{ $b->title ?: $loop->iteration }}" data-banner-current>
          @endif
          <em class="admin-config-banner__preview-label" data-banner-preview-label @if(! $url) hidden @endif>
            {{ $url ? 'Banner hiện tại' : '' }}
          </em>
          @unless($url)
            <span class="admin-config-banner__preview-empty">Ảnh không khả dụng · tải ảnh mới để khôi phục</span>
          @endunless
        </div>

        <p class="admin-config-banner__meta">
          {{ $b->original_name ?: 'Ảnh' }} · {{ $b->width }} × {{ $b->height }} px ·
          {{ number_format($b->size / 1024, 0, ',', '.') }} KB · cập nhật {{ $b->updated_at->format('d/m/Y H:i') }}
        </p>

        <form method="POST" action="{{ route('admin.banners.items.update', $b) }}" enctype="multipart/form-data"
          class="admin-config-banner__item-form" data-banner-form data-max-bytes="{{ $maxKb * 1024 }}">
          @csrf
          <div class="admin-config-banner__fields">
            <div class="admin-config-banner__field">
              <label for="banner-title-{{ $b->id }}">Tiêu đề</label>
              <input id="banner-title-{{ $b->id }}" name="title" type="text" maxlength="150"
                value="{{ $bag->any() ? old('title', $b->title) : $b->title }}" placeholder="Tiêu đề banner">
            </div>
            <div class="admin-config-banner__field">
              <label for="banner-link-{{ $b->id }}">Liên kết</label>
              <input id="banner-link-{{ $b->id }}" name="link_url" type="url" maxlength="2048"
                value="{{ $bag->any() ? old('link_url', $b->link_url) : $b->link_url }}"
                placeholder="https://…" class="@if($bag->has('link_url')) is-invalid @endif">
              @if($bag->has('link_url'))<span class="admin-config-banner__error" role="alert">{{ $bag->first('link_url') }}</span>@endif
            </div>
          </div>
          <p class="admin-config-banner__error" id="banner-image-error-{{ $b->id }}" role="alert" data-banner-error @if(! $bag->has('image')) hidden @endif>{{ $bag->first('image') }}</p>
          <div class="admin-config-banner__item-form-actions">
            <label class="admin-config-banner__file-picker admin-config-banner__file-picker--compact" for="banner-image-{{ $b->id }}">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5m-7 7 7-7 7 7"/><path d="M5 19h14"/></svg>
              <span>Đổi ảnh</span>
              <input type="file" id="banner-image-{{ $b->id }}" name="image" accept="image/jpeg,image/png,image/webp"
                class="@if($bag->has('image')) is-invalid @endif" data-banner-input aria-label="Chọn ảnh thay cho banner {{ $loop->iteration }}"
                aria-describedby="banner-upload-guidance banner-image-error-{{ $b->id }}">
            </label>
            <button type="submit" class="btn btn--primary btn--sm admin-config-banner__action-button" data-banner-submit>
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2Z"/><path d="M17 21v-8H7v8M7 3v5h8"/></svg>
              Lưu thay đổi
            </button>
          </div>
        </form>

        <div class="admin-config-banner__item-actions" aria-label="Thao tác thứ tự và xóa banner">
          <form method="POST" action="{{ route('admin.banners.items.move', $b) }}">
            @csrf @method('PATCH')<input type="hidden" name="direction" value="up">
            <button type="submit" class="admin-config-banner__icon-button" aria-label="Đưa banner lên trước" title="Lên" @disabled($loop->first)>↑</button>
          </form>
          <form method="POST" action="{{ route('admin.banners.items.move', $b) }}">
            @csrf @method('PATCH')<input type="hidden" name="direction" value="down">
            <button type="submit" class="admin-config-banner__icon-button" aria-label="Đưa banner xuống sau" title="Xuống" @disabled($loop->last)>↓</button>
          </form>
          <form method="POST" action="{{ route('admin.banners.items.destroy', $b) }}"
            onsubmit="return confirm('Xóa banner này? Không thể hoàn tác.')">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn--danger btn--sm admin-config-banner__delete">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18m-2 0-.9 14H5.9L5 6m4 0V4h6v2m-5 4v6m4-6v6"/></svg>
              Xóa banner
            </button>
          </form>
        </div>
      </article>
    @endforeach

    @if($list->count() < $max)
      <form method="POST" action="{{ route('admin.banners.items.store', $slot) }}" enctype="multipart/form-data"
        class="admin-config-banner__item admin-config-banner__item--add" data-banner-form data-banner-requires-image
        data-banner-preview-scope data-max-bytes="{{ $maxKb * 1024 }}">
        @csrf
        <div class="admin-config-banner__item-head">
          <div class="admin-config-banner__item-state">
            <span class="admin-config-banner__item-number">+</span>
            <strong>Thêm banner mới</strong>
          </div>
        </div>

        <div class="admin-config-banner__preview admin-config-banner__preview--empty" data-banner-frame>
          <em class="admin-config-banner__preview-label" data-banner-preview-label hidden></em>
          <span class="admin-config-banner__preview-empty">Chưa chọn ảnh</span>
        </div>

        <div class="admin-config-banner__fields">
          <div class="admin-config-banner__field">
            <label for="new-banner-title">Tiêu đề</label>
            <input id="new-banner-title" name="title" type="text" maxlength="150"
              value="{{ $newBag->any() ? old('title', '') : '' }}" placeholder="Tiêu đề banner">
          </div>
          <div class="admin-config-banner__field">
            <label for="new-banner-link">Liên kết</label>
            <input id="new-banner-link" name="link_url" type="url" maxlength="2048"
              value="{{ $newBag->any() ? old('link_url', '') : '' }}"
              placeholder="https://…" class="@if($newBag->has('link_url')) is-invalid @endif">
            @if($newBag->has('link_url'))<span class="admin-config-banner__error" role="alert">{{ $newBag->first('link_url') }}</span>@endif
          </div>
        </div>
        <p class="admin-config-banner__error" id="new-banner-image-error" role="alert" data-banner-error @if(! $newBag->has('image')) hidden @endif>{{ $newBag->first('image') }}</p>
        <div class="admin-config-banner__item-form-actions">
          <label class="admin-config-banner__file-picker admin-config-banner__file-picker--compact" for="new-banner-image">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5m-7 7 7-7 7 7"/><path d="M5 19h14"/></svg>
            <span>Chọn ảnh</span>
            <input type="file" id="new-banner-image" name="image" accept="image/jpeg,image/png,image/webp"
              class="@if($newBag->has('image')) is-invalid @endif" required data-banner-input
              aria-describedby="banner-upload-guidance new-banner-image-error">
          </label>
          <button type="submit" class="btn btn--primary btn--sm admin-config-banner__action-button" data-banner-submit disabled>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14m-7-7h14"/></svg>
            Thêm banner
          </button>
        </div>
        <input type="hidden" name="is_active" value="0">
        <label class="admin-config-banner__new-toggle">
          <input type="checkbox" name="is_active" value="1" checked>
          <span>Hiển thị ngay sau khi thêm</span>
        </label>
      </form>
    @else
      <p class="admin-config-banner__limit-note">Đã đạt giới hạn {{ $max }} banner. Hãy xóa bớt banner trước khi thêm ảnh mới.</p>
    @endif
  </div>
</article>
