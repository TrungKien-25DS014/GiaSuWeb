{{-- Slot nhiều banner (trang chủ). Biến: $slot, $meta, $list (Collection<SiteBanner>), $maxKb --}}
@php
  $max = \App\Models\SiteBanner::MAX_PER_MULTI_SLOT;
  $newBag = $errors->getBag('new-'.$slot);
@endphp
<article class="card ab-card" id="banner-{{ $slot }}">
  <div class="card__body">
    <div class="ab-card__head">
      <div>
        <h2 class="ab-card__title">{{ $meta['label'] }}</h2>
        <p class="text-secondary text-sm">{{ $meta['description'] }}
          <a class="link-underline" href="{{ route($meta['route']) }}" target="_blank" rel="noopener">Xem trang ↗</a></p>
      </div>
      <span class="badge {{ $list->where('is_active', true)->isNotEmpty() ? 'badge--success' : 'badge--warning' }}">
        {{ $list->where('is_active', true)->count() }}/{{ $list->count() }} banner đang bật
      </span>
    </div>

    @forelse($list as $b)
      @php $bag = $errors->getBag('item-'.$b->id); $url = $b->url(); @endphp
      <div class="ab-item" id="banner-item-{{ $b->id }}">
        <div class="ab-preview">
          <p class="ab-preview__label">#{{ $loop->iteration }} · {{ $b->is_active ? 'Đang hiển thị' : 'Đang tắt' }}@unless($url) · <strong>file ảnh bị mất — hãy tải lại ảnh</strong>@endunless</p>
          <div class="pb {{ $url ? '' : 'pb--fallback' }} ab-preview__frame">
            @if($url)<img class="pb__img" src="{{ $url }}" alt="Banner trang chủ: {{ $b->title ?: 'banner '.$b->id }}">@endif
          </div>
          <p class="text-tertiary text-sm">{{ $b->original_name ?: 'Ảnh' }} · {{ $b->width }}×{{ $b->height }} px · {{ number_format($b->size / 1024, 0, ',', '.') }} KB · cập nhật {{ $b->updated_at->format('d/m/Y H:i') }}</p>
        </div>

        <form method="POST" action="{{ route('admin.banners.items.update', $b) }}" enctype="multipart/form-data" class="ab-form" data-banner-form data-max-bytes="{{ $maxKb * 1024 }}">
          @csrf
          <div class="form-row">
            <div class="form-group">
              <label class="form-label" for="bt-{{ $b->id }}">Tiêu đề (không bắt buộc)</label>
              <input id="bt-{{ $b->id }}" name="title" class="form-input" maxlength="150" value="{{ old('title', $b->title) }}">
            </div>
            <div class="form-group">
              <label class="form-label" for="bl-{{ $b->id }}">Liên kết khi bấm (https://…)</label>
              <input id="bl-{{ $b->id }}" name="link_url" class="form-input @if($bag->has('link_url')) form-input--error @endif" maxlength="2048" value="{{ old('link_url', $b->link_url) }}">
              @if($bag->has('link_url'))<p class="ab-error" role="alert">{{ $bag->first('link_url') }}</p>@endif
            </div>
          </div>
          <label class="form-label" for="bf-{{ $b->id }}">Thay ảnh (để trống = giữ ảnh hiện tại)</label>
          <input type="file" id="bf-{{ $b->id }}" name="image" accept="image/jpeg,image/png,image/webp" class="form-input @if($bag->has('image')) form-input--error @endif" data-banner-input>
          <p class="ab-error" role="alert" data-banner-error @if(! $bag->has('image')) hidden @endif>{{ $bag->first('image') }}</p>
          <label class="text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($b->is_active)> Hiển thị trên trang chủ</label>
          <div class="ab-actions"><button type="submit" class="btn btn--primary btn--sm">Lưu thay đổi</button></div>
        </form>

        <div class="ab-actions" style="margin-top:var(--space-2)">
          <form method="POST" action="{{ route('admin.banners.items.move', $b) }}">@csrf @method('PATCH')<input type="hidden" name="direction" value="up"><button class="btn btn--outline btn--sm" @disabled($loop->first)>↑ Lên</button></form>
          <form method="POST" action="{{ route('admin.banners.items.move', $b) }}">@csrf @method('PATCH')<input type="hidden" name="direction" value="down"><button class="btn btn--outline btn--sm" @disabled($loop->last)>↓ Xuống</button></form>
          <form method="POST" action="{{ route('admin.banners.items.toggle', $b) }}">@csrf @method('PATCH')<button class="btn btn--outline btn--sm">{{ $b->is_active ? 'Tắt hiển thị' : 'Bật hiển thị' }}</button></form>
          <form method="POST" action="{{ route('admin.banners.items.destroy', $b) }}" onsubmit="return confirm('Xóa banner này? Không thể hoàn tác.')">@csrf @method('DELETE')<button class="btn btn--danger btn--sm">Xóa</button></form>
        </div>
      </div>
      <hr>
    @empty
      <p class="text-secondary text-sm">Chưa có banner nào. Trang chủ vẫn hoạt động bình thường khi không có banner.</p>
    @endforelse

    @if($list->count() < $max)
      <h3 class="tutor-detail__subheading">Thêm banner mới ({{ $list->count() }}/{{ $max }})</h3>
      <form method="POST" action="{{ route('admin.banners.items.store', $slot) }}" enctype="multipart/form-data" class="ab-form" data-banner-form data-max-bytes="{{ $maxKb * 1024 }}">
        @csrf
        <div class="form-row">
          <div class="form-group">
            <label class="form-label" for="new-title">Tiêu đề (không bắt buộc)</label>
            <input id="new-title" name="title" class="form-input" maxlength="150">
          </div>
          <div class="form-group">
            <label class="form-label" for="new-link">Liên kết khi bấm (https://…)</label>
            <input id="new-link" name="link_url" class="form-input @if($newBag->has('link_url')) form-input--error @endif" maxlength="2048">
            @if($newBag->has('link_url'))<p class="ab-error" role="alert">{{ $newBag->first('link_url') }}</p>@endif
          </div>
        </div>
        <label class="form-label" for="new-file">Ảnh banner * (1920×600 khuyến nghị, tối đa {{ $maxKb / 1024 }} MB)</label>
        <input type="file" id="new-file" name="image" accept="image/jpeg,image/png,image/webp" class="form-input @if($newBag->has('image')) form-input--error @endif" required data-banner-input>
        <p class="ab-error" role="alert" data-banner-error @if(! $newBag->has('image')) hidden @endif>{{ $newBag->first('image') }}</p>
        <label class="text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> Hiển thị ngay</label>
        <div class="ab-actions"><button type="submit" class="btn btn--primary">Thêm banner</button></div>
      </form>
    @else
      <p class="text-secondary text-sm">Đã đạt tối đa {{ $max }} banner. Hãy xóa bớt trước khi thêm.</p>
    @endif
  </div>
</article>
