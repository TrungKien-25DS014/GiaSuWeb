{{-- Banner đầu trang do Admin quản lý. Biến: $bannerUrl (string|null). Chưa cấu hình -> nền dự phòng, không phát sinh lỗi. --}}
<div class="pb{{ empty($bannerUrl) ? ' pb--fallback' : '' }}" @if(empty($bannerUrl)) aria-hidden="true" @endif>
  @if(!empty($bannerUrl))
    <img class="pb__img" src="{{ $bannerUrl }}" alt="" decoding="async" fetchpriority="high">
  @endif
</div>
