@props([
  'theme',
  'eyebrow',
  'title',
  'description' => '',
  'sidebarTitle' => 'Hệ thống quản trị',
  'sidebarNote' => 'Điều hướng chức năng quản trị',
])

<div class="{{ $theme }}__shell">
  <aside class="{{ $theme }}__sidebar admin-page-shell__sidebar" aria-label="Điều hướng quản trị">
    @include('components.admin-sidebar')
    <div class="{{ $theme }}__sidebar-foot admin-page-shell__sidebar-foot">
      @if(isset($sidebarFooter) && $sidebarFooter->isNotEmpty())
        {{ $sidebarFooter }}
      @else
        <strong>{{ $sidebarTitle }}</strong>
        <span><i aria-hidden="true"></i>{{ $sidebarNote }}</span>
      @endif
    </div>
  </aside>

  <div {{ $attributes->merge(['class' => $theme.'__content']) }}>
    <header class="{{ $theme }}__hero">
      <div class="{{ $theme }}__hero-grid" aria-hidden="true"></div>
      <div class="{{ $theme }}__hero-copy">
        <p class="{{ $theme }}__eyebrow">{{ $eyebrow }}</p>
        <h1>{{ $title }}</h1>
        @if($description !== '')
          <p class="{{ $theme }}__hero-desc">{{ $description }}</p>
        @endif
        @if(isset($heroMeta) && $heroMeta->isNotEmpty())
          {{ $heroMeta }}
        @endif
      </div>
      @if(isset($heroActions) && $heroActions->isNotEmpty())
        <div class="{{ $theme }}__hero-actions">{{ $heroActions }}</div>
      @endif
    </header>

    {{ $slot }}
  </div>
</div>
