@if ($paginator->hasPages())
<nav class="pagination" aria-label="{{ __('site.pagination') }}">
    @if ($paginator->onFirstPage())
        <span class="page-link page-step" aria-disabled="true"><x-site.icon name="arrow-left" /><span class="page-step-label">{{ __('site.previous_page') }}</span></span>
    @else
        <a class="page-link page-step" href="{{ $paginator->previousPageUrl() }}" rel="prev"><x-site.icon name="arrow-left" /><span class="page-step-label">{{ __('site.previous_page') }}</span></a>
    @endif
    <div class="pagination-pages">
        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="page-gap" aria-hidden="true">{{ $element }}</span>
            @else
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="page-link" aria-current="page" aria-label="{{ __('site.page_number', ['page' => $page]) }}">{{ $page }}</span>
                    @else
                        <a class="page-link" href="{{ $url }}" aria-label="{{ __('site.page_number', ['page' => $page]) }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach
    </div>
    @if (method_exists($paginator, 'lastPage'))<p class="page-summary">{{ __('site.page_of', ['current' => $paginator->currentPage(), 'last' => $paginator->lastPage()]) }}</p>@endif
    @if ($paginator->hasMorePages())
        <a class="page-link page-step" href="{{ $paginator->nextPageUrl() }}" rel="next"><span class="page-step-label">{{ __('site.next_page') }}</span><x-site.icon name="arrow-right" /></a>
    @else
        <span class="page-link page-step" aria-disabled="true"><span class="page-step-label">{{ __('site.next_page') }}</span><x-site.icon name="arrow-right" /></span>
    @endif
</nav>
@endif
