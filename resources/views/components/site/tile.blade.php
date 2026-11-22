@props(['href', 'icon', 'title', 'description' => null])
<a href="{{ $href }}" {{ $attributes->class(['tile']) }}><span class="tile-icon" aria-hidden="true"><x-site.icon :name="$icon" /></span><span class="tile-body"><span class="tile-title">{{ $title }}</span>@if($description)<span class="tile-desc">{{ $description }}</span>@endif</span><x-site.icon name="arrow-right" class="tile-arrow" /></a>
