{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/">
<channel>
<title>{{ \App\Support\Seo::siteName() }} — {{ __('site.blog') }}</title>
<link>{{ route('site.index', [$locale, 'blog']) }}</link>
<atom:link href="{{ route('site.feed', $locale) }}" rel="self" type="application/rss+xml"/>
<description>{{ \App\Support\Seo::description() }}</description>
<language>{{ $locale }}</language>
@if($items->isNotEmpty())<lastBuildDate>{{ $items->max(fn ($item) => $item->updated_at)->toRfc2822String() }}</lastBuildDate>@endif
@foreach($items as $item)
<item>
<title>{{ $item->title }}</title>
<link>{{ route('site.show', [$locale, 'blog', $item->slug]) }}</link>
<guid isPermaLink="false">{{ $item->id }}</guid>
<pubDate>{{ $item->publicDate()->toRfc2822String() }}</pubDate>
@if($item->content->author)<dc:creator>{{ $item->content->author->name }}</dc:creator>@endif
@if($item->content->category)<category>{{ $item->content->category->label }}</category>@endif
<description>{{ $item->excerpt ?: \Illuminate\Support\Str::limit(strip_tags(\App\Services\ContentRenderer::render($item->body)), 300) }}</description>
<content:encoded>{{ \App\Services\ContentRenderer::render($item->body) }}</content:encoded>
</item>
@endforeach
</channel>
</rss>
