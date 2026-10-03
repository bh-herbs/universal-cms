@if ($paginator->hasPages())
    <nav class="pagination">
        @if ($paginator->previousPageUrl())
            <a href="{{ $paginator->previousPageUrl() }}">← Новее</a>
        @endif
        <span class="muted">Страница {{ $paginator->currentPage() }} из {{ $paginator->lastPage() }}</span>
        @if ($paginator->nextPageUrl())
            <a href="{{ $paginator->nextPageUrl() }}">Старше →</a>
        @endif
    </nav>
@endif
