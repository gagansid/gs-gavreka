@props(['items' => [], 'variant' => 'rail'])
@if(count($items) >= 3)
@if($variant === 'details')
<details {{ $attributes->class(['toc-details']) }}>
    <summary>{{ __('site.toc') }}<x-site.icon name="chevron-down" /></summary>
    <nav class="toc" aria-label="{{ __('site.toc') }}" data-toc><ol>@foreach($items as $entry)<li><a href="#{{ $entry['id'] }}">{{ $entry['text'] }}</a></li>@endforeach</ol></nav>
</details>
@else
<nav {{ $attributes->class(['toc']) }} aria-label="{{ __('site.toc') }}" data-toc>
    <p class="toc-title">{{ __('site.toc') }}</p>
    <ol>@foreach($items as $entry)<li><a href="#{{ $entry['id'] }}">{{ $entry['text'] }}</a></li>@endforeach</ol>
</nav>
@endif
@endif
