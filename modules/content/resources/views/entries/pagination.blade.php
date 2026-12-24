@if ($paginator->hasPages())
    <nav class="pagination" aria-label="{{ __('content::content.pages') }}">
        @if ($paginator->previousPageUrl())
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev">← {{ __('content::content.previous') }}</a>
        @endif
        <span class="muted">{{ __('content::content.page', ['current' => $paginator->currentPage(), 'last' => $paginator->lastPage()]) }}</span>
        @if ($paginator->nextPageUrl())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('content::content.next') }} →</a>
        @endif
    </nav>
@endif
