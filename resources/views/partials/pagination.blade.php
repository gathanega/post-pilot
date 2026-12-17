@if ($paginator->total() > 0)
    <div class="pagination">
        <span>Showing {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ $paginator->total() }}</span>
        @if ($paginator->hasPages())
            <div class="pages">
                @if ($paginator->onFirstPage())
                    <span class="page disabled" aria-hidden="true">‹</span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous page">‹</a>
                @endif

                @foreach ($elements as $element)
                    @if (is_string($element))
                        <span class="page disabled">{{ $element }}</span>
                    @endif
                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            @if ($page == $paginator->currentPage())
                                <span class="page current" aria-current="page">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}">{{ $page }}</a>
                            @endif
                        @endforeach
                    @endif
                @endforeach

                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next page">›</a>
                @else
                    <span class="page disabled" aria-hidden="true">›</span>
                @endif
            </div>
        @endif
    </div>
@endif
