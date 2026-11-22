{{-- Items: [[label, url|null], ...]; the last item is the current page. Labels match the BreadcrumbList JSON-LD. --}}
@props(['items' => []])
@if(count($items) > 1)
@php($back = collect(array_slice($items, 0, -1))->last(fn ($item) => filled($item[1])))
<nav {{ $attributes->class(['breadcrumbs']) }} aria-label="{{ __('site.breadcrumb') }}">
    <ol>
        @foreach($items as [$label, $url])
            <li>@if($loop->last)<span aria-current="page">{{ $label }}</span>@elseif($url)<a href="{{ $url }}">{{ $label }}</a>@else<span>{{ $label }}</span>@endif</li>
        @endforeach
    </ol>
    @if($back)<a class="breadcrumbs-back" href="{{ $back[1] }}"><x-site.icon name="chevron-left" />{{ $back[0] }}</a>@endif
</nav>
@endif
