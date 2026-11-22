{{-- 16:10 frame: the image is never cropped; leftover space shows a blurred translucent copy (--media-ambient). --}}
@props(['src' => null, 'alt' => '', 'dark' => false, 'priority' => false, 'width' => 1600, 'height' => 1000])
@php($ambient = $src ? 'url("'.str_replace(['"', "'", '(', ')', ' ', '\\'], ['%22', '%27', '%28', '%29', '%20', '%5C'], $src).'")' : null)
<span {{ $attributes->class(['media-frame', 'media-frame-dark' => $dark]) }} @if($ambient) style="--media-ambient: {{ $ambient }}" @endif data-img-fallback>
    @if($src)<img src="{{ $src }}" alt="{{ $alt }}" width="{{ $width }}" height="{{ $height }}" decoding="async" @if($priority) fetchpriority="high" @else loading="lazy" @endif>@endif
    <span class="media-fallback" aria-hidden="true"><img src="{{ asset('brand/mark.svg') }}" alt="" width="48" height="48"></span>
</span>
