@if ($paginator->hasPages())
<nav class="pagination-nav" aria-label="{{ __('site.pagination') }}">
    @if ($paginator->onFirstPage())
        <span class="button button-outline" aria-disabled="true">{!! __('pagination.previous') !!}</span>
    @else
        <a class="button button-outline" href="{{ $paginator->previousPageUrl() }}" rel="prev">{!! __('pagination.previous') !!}</a>
    @endif
    <div class="pagination-pages">
        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="pagination-gap" aria-hidden="true">{{ $element }}</span>
            @else
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="button" aria-current="page" aria-label="{{ __('site.page_number', ['page' => $page]) }}">{{ $page }}</span>
                    @else
                        <a class="button button-outline" href="{{ $url }}" aria-label="{{ __('site.page_number', ['page' => $page]) }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach
    </div>
    @if ($paginator->hasMorePages())
        <a class="button button-outline" href="{{ $paginator->nextPageUrl() }}" rel="next">{!! __('pagination.next') !!}</a>
    @else
        <span class="button button-outline" aria-disabled="true">{!! __('pagination.next') !!}</span>
    @endif
</nav>
@endif
