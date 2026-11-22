@props(['href'])
<a href="{{ $href }}" {{ $attributes->class(['chip']) }}><span class="chip-hash" aria-hidden="true">#</span>{{ $slot }}</a>
