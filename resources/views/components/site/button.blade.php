@props(['href' => null, 'variant' => 'primary', 'icon' => null, 'iconStart' => null, 'type' => 'button', 'block' => false, 'external' => false, 'current' => false])
@php($classes = ['btn', 'btn-'.$variant, 'btn-block' => $block])
@if($href)
<a href="{{ $href }}" {{ $attributes->class($classes) }}@if($external) rel="noopener noreferrer"@endif @if($current) aria-current="page"@endif>@if($iconStart)<x-site.icon :name="$iconStart" />@endif<span>{{ $slot }}</span>@if($icon)<x-site.icon :name="$icon" />@endif</a>
@else
<button type="{{ $type }}" {{ $attributes->class($classes) }}>@if($iconStart)<x-site.icon :name="$iconStart" />@endif<span>{{ $slot }}</span>@if($icon)<x-site.icon :name="$icon" />@endif</button>
@endif
