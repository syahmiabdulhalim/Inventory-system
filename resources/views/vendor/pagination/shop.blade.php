@if ($paginator->hasPages())
    @php($link = 'rounded-lg px-3 py-1.5 font-medium focus-visible:outline focus-visible:outline-2 focus-visible:outline-board')
    <nav aria-label="Pages" class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-rule pt-4 text-sm">
        <p class="text-steel">
            Showing <span class="font-medium text-ink">{{ number_format($paginator->firstItem()) }}</span> to
            <span class="font-medium text-ink">{{ number_format($paginator->lastItem()) }}</span> of
            <span class="font-medium text-ink">{{ number_format($paginator->total()) }}</span>
        </p>
        <ul class="flex flex-wrap items-center gap-1">
            <li>
                @if ($paginator->onFirstPage())
                    <span class="{{ $link }} text-steel/60" aria-disabled="true">Previous</span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $link }} text-board hover:bg-mist">Previous</a>
                @endif
            </li>
            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span class="px-2 text-steel">{{ $element }}</span></li>
                @else
                    @foreach ($element as $page => $url)
                        <li>
                            @if ($page == $paginator->currentPage())
                                <span aria-current="page" class="{{ $link }} bg-board text-white">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" aria-label="Page {{ $page }}" class="{{ $link }} text-ink hover:bg-mist">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach
            <li>
                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $link }} text-board hover:bg-mist">Next</a>
                @else
                    <span class="{{ $link }} text-steel/60" aria-disabled="true">Next</span>
                @endif
            </li>
        </ul>
    </nav>
@endif
