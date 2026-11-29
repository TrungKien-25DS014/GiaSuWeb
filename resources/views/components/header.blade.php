{{-- Logo thương hiệu GiaSuWeb. Tham số tùy chọn: $tag (nhãn vai trò), $inverse (footer nền tối). --}}
<a href="{{ route('home') }}" class="brand-logo{{ !empty($inverse) ? ' brand-logo--inverse' : '' }}">
  <span class="brand-logo__mark" aria-hidden="true">
    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <path d="M22 10 12 5 2 10l10 5 10-5Z" fill="currentColor" fill-opacity=".18"/>
      <path d="M6 12.5v4.2c0 1.4 2.7 2.8 6 2.8s6-1.4 6-2.8v-4.2"/>
      <path d="M22 10v5"/>
    </svg>
  </span>
  <span class="brand-logo__name">GiaSu<span class="brand-logo__accent">Web</span></span>
  @if(!empty($tag))
    <span class="tag" style="margin-left: 4px; font-size: 10px; padding: 2px 8px;">{{ $tag }}</span>
  @endif
</a>
