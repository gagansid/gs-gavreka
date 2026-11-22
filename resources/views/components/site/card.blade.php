{{-- One link per card (the title, stretched over the card), so keyboard users meet a single tab stop. --}}
@props(['item', 'kind', 'showType' => false, 'horizontal' => false, 'term' => null])
@php
    $cardKind = $item->search_kind ?? $kind;
    $content = $item->content;
    $url = route('site.show', [app()->getLocale(), $cardKind, $item->slug]);
    $date = $item->publicDate();
    $excerpt = \Illuminate\Support\Str::limit((string) $item->excerpt, 240);
    $title = $term ? \App\Support\Highlight::html($item->title, $term) : e($item->title);
    $excerpt = $term ? \App\Support\Highlight::html($excerpt, $term) : e($excerpt);
@endphp
<article {{ $attributes->class(['card', 'card-horizontal' => $horizontal]) }}>
    <div class="card-media" data-img-fallback>
        @if($content->cover_image)<img src="{{ asset('storage/'.$content->cover_image) }}" alt="" width="800" height="500" loading="lazy" decoding="async">@endif
        <div class="card-art" aria-hidden="true"><img src="{{ asset('brand/mark.svg') }}" alt="" width="48" height="48"><span>{{ __('site.'.$cardKind) }}</span></div>
    </div>
    <div class="card-body">
        <div class="card-meta">
            @if($showType)<x-site.badge :icon="$cardKind === 'blog' ? 'book' : 'layers'">{{ __('site.'.$cardKind) }}</x-site.badge>@endif
            <x-site.badge tone="brand">{{ $content->category?->label ?? __('site.'.$cardKind) }}</x-site.badge>
            @if($date)<time datetime="{{ $date->toAtomString() }}">{{ $date->timezone($site->get('timezone', 'Asia/Jakarta'))->translatedFormat($site->get('date_format', 'd M Y')) }}</time>@endif
        </div>
        <h3 class="card-title"><a class="card-link" href="{{ $url }}">{!! $title !!}</a></h3>
        @if($item->excerpt)<p class="card-excerpt">{!! $excerpt !!}</p>@endif
        <div class="card-footer">
            @if($content->author)<span class="card-author"><x-site.avatar :user="$content->author" /><span>{{ $content->author->name }}</span></span>@else<span></span>@endif
            <span class="card-more" aria-hidden="true">{{ __('site.read_more') }}<x-site.icon name="arrow-right" /></span>
        </div>
    </div>
</article>
