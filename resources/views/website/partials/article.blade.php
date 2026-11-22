@php
    $author = $item->content->author;
    $authorLinked = $author && in_array((string) $item->content->author_id, $profiles, true);
    $cover = $item->content->cover_image ? asset('storage/'.$item->content->cover_image) : null;
    $coverAlt = $item->content->coverAlt() ?: $item->title;
@endphp
<article aria-labelledby="content-title">
    <header class="article-header">
        <div class="site-container">
            <div class="reading">
                <x-site.breadcrumbs :items="$crumbs" />
                <p class="eyebrow">{{ $item->content->category?->label ?? __('site.blog') }}</p>
                <h1 id="content-title" class="article-title">{{ $item->title }}</h1>
                @if($item->excerpt)<p class="lead">{{ $item->excerpt }}</p>@endif
                <div class="byline">
                    @if($author)<x-site.avatar :user="$author" size="md" />@endif
                    <div class="byline-text">
                        @if($author)<span class="byline-name">{{ __('site.by') }} @if($authorLinked)<a href="{{ route('site.author', [$locale, $item->content->author_id]) }}">{{ $author->name }}</a>@else{{ $author->name }}@endif</span>@endif
                        <span class="byline-meta">
                            @if($date)<time datetime="{{ $date->toAtomString() }}">{{ $dateLabel }}</time><span aria-hidden="true">·</span>@endif
                            <span>{{ __('site.reading_time', ['minutes' => max(1, $doc['minutes'])]) }}</span>
                        </span>
                    </div>
                    <x-site.share />
                </div>
            </div>
        </div>
    </header>
    @if($cover)
        <div class="site-container article-cover">
            <x-site.media-trigger :href="$cover" :title="$coverAlt">
                <x-site.media-frame :src="$cover" :alt="$coverAlt" priority />
            </x-site.media-trigger>
        </div>
    @endif
    <div class="site-container article-layout">
        <div class="article-main">
            <x-site.toc :items="$doc['toc']" variant="details" />
            <div class="prose" data-media-scope>{!! $doc['html'] !!}</div>
            <footer class="content-footer">
                <div class="content-footer-row">
                    @if($item->content->tags->isNotEmpty())
                        <ul class="tag-list" aria-label="{{ __('site.tags') }}">@foreach($item->content->tags as $tag)<li><x-site.chip :href="route('site.tag', [$locale, $tag->slug])">{{ $tag->label }}</x-site.chip></li>@endforeach</ul>
                    @else<span></span>@endif
                    <x-site.share />
                </div>
                @if($author)
                    <div class="author-card">
                        <x-site.avatar :user="$author" size="md" />
                        <div class="author-card-text">
                            <span class="author-card-label">{{ __('site.written_by') }}</span>
                            @if($authorLinked)<a class="author-card-name" href="{{ route('site.author', [$locale, $item->content->author_id]) }}">{{ $author->name }}</a>@else<span class="author-card-name">{{ $author->name }}</span>@endif
                            @if($author->bio)<p>{{ \Illuminate\Support\Str::limit($author->bio, 220) }}</p>@endif
                        </div>
                    </div>
                @endif
            </footer>
        </div>
        @if(count($doc['toc']) >= 3)<aside class="article-rail" aria-label="{{ __('site.toc') }}"><x-site.toc :items="$doc['toc']" /></aside>@endif
    </div>
</article>
@if(($relatedPosts ?? collect())->isNotEmpty())
<section class="section section-tinted" aria-labelledby="related-posts">
    <div class="site-container">
        <x-site.section-heading id="related-posts" :eyebrow="__('site.keep_exploring')" :title="__('site.related_articles')" :link="route('site.index', [$locale, 'blog'])" :link-label="__('site.all_posts')" />
        <x-site.card-grid :items="$relatedPosts" kind="blog" :horizontal-single="false" />
    </div>
</section>
@endif
