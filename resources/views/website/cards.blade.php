<div class="card-grid">
    @forelse($items as $item)
        @php($cardKind = $item->search_kind ?? $kind)
        <article @class(['content-card', 'content-card-post' => $cardKind === 'blog'])>
            <a class="card-image" tabindex="-1" aria-hidden="true" href="{{ route('site.show', [app()->getLocale(), $cardKind, $item->slug]) }}">
                @if($item->content->cover_image)
                    <img loading="lazy" src="{{ asset('storage/'.$item->content->cover_image) }}" alt="" width="640" height="400">
                @else
                    <div class="card-art"><img src="{{ asset('brand/mark.svg') }}" alt="" width="64" height="64"><span>GAVREKA / {{ __('site.'.$cardKind) }}</span></div>
                @endif
            </a>
            <div class="card-body">
                <div class="card-meta"><span>{{ $item->content->category?->label ?? __('site.'.$cardKind) }}</span><time datetime="{{ $item->publicDate()?->toAtomString() }}">{{ $item->publicDate()?->timezone($site->get('timezone', 'Asia/Jakarta'))->translatedFormat($site->get('date_format', 'd M Y')) }}</time></div>
                <h3><a href="{{ route('site.show', [app()->getLocale(), $cardKind, $item->slug]) }}">{{ $item->title }}</a></h3>
                <p>{{ Str::limit($item->excerpt, 150) }}</p>
                <div class="card-bottom"><span>{{ $item->content->author?->name }}</span><a class="card-read" aria-label="{{ __('site.view_content', ['title' => $item->title]) }}" href="{{ route('site.show', [app()->getLocale(), $cardKind, $item->slug]) }}"><x-site.icon /></a></div>
            </div>
        </article>
    @empty
        <div class="empty-state"><span class="icon-box"><x-site.icon :name="$kind === 'blog' ? 'book' : 'layers'" /></span><div><h3>{{ request()->filled('q') || request()->filled('category') || request()->filled('tag') ? __('site.no_results') : __('site.empty') }}</h3><p>{{ request()->filled('q') || request()->filled('category') || request()->filled('tag') ? __('site.no_results_desc') : __('site.empty_desc') }}</p></div></div>
    @endforelse
</div>
