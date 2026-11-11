@if ($paginator->hasPages())
  <nav class="flex flex-col gap-3 border-t border-line px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5" role="navigation" aria-label="Pagination">
    <p class="text-[11.5px] text-muted">
      Showing <span class="font-medium text-sub">{{ $paginator->firstItem() }}</span>–<span class="font-medium text-sub">{{ $paginator->lastItem() }}</span>
      of <span class="font-medium text-sub">{{ $paginator->total() }}</span>
    </p>

    <div class="flex flex-wrap items-center gap-1">
      @if ($paginator->onFirstPage())
        <span class="btn btn-secondary btn-sm pointer-events-none opacity-50" aria-disabled="true">Previous</span>
      @else
        <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="btn btn-secondary btn-sm">Previous</a>
      @endif

      @foreach ($elements as $element)
        @if (is_string($element))
          <span class="px-2 font-mono text-[11px] text-muted">{{ $element }}</span>
        @endif

        @if (is_array($element))
          @foreach ($element as $page => $url)
            @if ($page == $paginator->currentPage())
              <span class="btn btn-primary btn-sm pointer-events-none" aria-current="page">{{ $page }}</span>
            @else
              <a href="{{ $url }}" class="btn btn-secondary btn-sm">{{ $page }}</a>
            @endif
          @endforeach
        @endif
      @endforeach

      @if ($paginator->hasMorePages())
        <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="btn btn-secondary btn-sm">Next</a>
      @else
        <span class="btn btn-secondary btn-sm pointer-events-none opacity-50" aria-disabled="true">Next</span>
      @endif
    </div>
  </nav>
@endif
