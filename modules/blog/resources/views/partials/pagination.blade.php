@if ($paginator->hasPages())
    <nav class="pagination">
        @if ($paginator->previousPageUrl())
            <a href="{{ $paginator->previousPageUrl() }}">← {{ __('blog::blog.newer') }}</a>
        @endif
        <span class="muted">{{ __('blog::blog.page', ['current' => $paginator->currentPage(), 'last' => $paginator->lastPage()]) }}</span>
        @if ($paginator->nextPageUrl())
            <a href="{{ $paginator->nextPageUrl() }}">{{ __('blog::blog.older') }} →</a>
        @endif
    </nav>
@endif
