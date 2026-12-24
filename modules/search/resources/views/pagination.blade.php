@if ($paginator->hasPages())
    <nav class="pagination" aria-label="{{ __('search::search.pages') }}">
        @if ($paginator->previousPageUrl())
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev">← {{ __('search::search.previous') }}</a>
        @endif
        <span class="muted">{{ __('search::search.page', ['current' => $paginator->currentPage(), 'last' => $paginator->lastPage()]) }}</span>
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('search::search.next') }} →</a>
        @endif
    </nav>
@endif
