@props(['id' => null, 'eyebrow' => null, 'title', 'description' => null, 'link' => null, 'linkLabel' => null])
<div {{ $attributes->class(['section-heading']) }}>
    <div class="section-heading-text">
        @if($eyebrow)<p class="eyebrow">{{ $eyebrow }}</p>@endif
        <h2 @if($id) id="{{ $id }}" @endif>{{ $title }}</h2>
        @if($description)<p>{{ $description }}</p>@endif
    </div>
    @if($link)<a class="text-link" href="{{ $link }}">{{ $linkLabel }}<x-site.icon name="arrow-right" /></a>@endif
</div>
