@if ($paginator->hasPages())
<nav class="pagination" aria-label="Phân trang">
  @if ($paginator->onFirstPage())
    <span class="pagination__item" aria-disabled="true" aria-label="Trang trước">←</span>
  @else
    <a href="{{ $paginator->previousPageUrl() }}" class="pagination__item" rel="prev" aria-label="Trang trước">←</a>
  @endif

  @foreach ($elements as $element)
    @if (is_string($element))
      <span class="pagination__item">{{ $element }}</span>
    @endif
    @if (is_array($element))
      @foreach ($element as $page => $url)
        @if ($page == $paginator->currentPage())
          <span class="pagination__item pagination__item--active" aria-current="page">{{ $page }}</span>
        @else
          <a href="{{ $url }}" class="pagination__item" aria-label="Trang {{ $page }}">{{ $page }}</a>
        @endif
      @endforeach
    @endif
  @endforeach

  @if ($paginator->hasMorePages())
    <a href="{{ $paginator->nextPageUrl() }}" class="pagination__item" rel="next" aria-label="Trang sau">→</a>
  @else
    <span class="pagination__item" aria-disabled="true" aria-label="Trang sau">→</span>
  @endif
</nav>
@endif
