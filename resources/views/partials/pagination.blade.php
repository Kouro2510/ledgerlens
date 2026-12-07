@if ($paginator->hasPages())
    <div class="pagination">
        <span>
            @if ($paginator->onFirstPage())
                <span class="muted">Previous</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}">Previous</a>
            @endif
        </span>
        <span>Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
        <span>
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}">Next</a>
            @else
                <span class="muted">Next</span>
            @endif
        </span>
    </div>
@endif
