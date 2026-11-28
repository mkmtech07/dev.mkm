@if($paginator->hasPages())
    <nav class="pagination" aria-label="{{ $label }}">
        @if($paginator->previousPageUrl())<a href="{{ $paginator->previousPageUrl() }}">Previous</a>@endif
        <span>Page {{ $paginator->currentPage() }}</span>
        @if($paginator->nextPageUrl())<a href="{{ $paginator->nextPageUrl() }}">Next</a>@endif
    </nav>
@endif
