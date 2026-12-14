@if ($paginator->hasPages())
    <nav class="pagination" aria-label="{{ __('Pagination') }}">
        @if ($paginator->onFirstPage())
            <span class="disabled">‹</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev">‹</a>
        @endif
        @if (method_exists($paginator, 'lastPage'))
            @for ($p = max(1, $paginator->currentPage() - 3); $p <= min($paginator->lastPage(), $paginator->currentPage() + 3); $p++)
                @if ($p === $paginator->currentPage())
                    <span class="current">{{ $p }}</span>
                @else
                    <a href="{{ $paginator->url($p) }}">{{ $p }}</a>
                @endif
            @endfor
        @endif
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next">›</a>
        @else
            <span class="disabled">›</span>
        @endif
    </nav>
@endif
