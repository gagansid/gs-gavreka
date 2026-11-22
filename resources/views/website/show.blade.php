@extends('website.layout')
@section('title', \App\Support\Seo::title($item->seo_title ?: $item->title))
@section('description',(string)($item->seo_description ?: $item->excerpt))
@php($seo = ($preview ?? false) ? [] : \App\Support\Seo::content($item, $kind))
@section('content')
@php($profiles = \App\Services\PublicProfiles::available(collect([$item->content->author_id])->merge($kind === 'projects' ? $item->content->members->pluck('id') : []), app()->getLocale()))
@if($preview ?? false)<div class="site-container notice" role="status">{{ __('editor.preview_notice') }}</div>@endif
<div @class(['site-container project-page' => $kind === 'projects'])>
<article @class(['article', 'site-container' => $kind !== 'projects', 'project-main' => $kind === 'projects'])><a class="text-link" href="{{ route('site.index',[app()->getLocale(),$kind]) }}"><x-site.icon name="arrow-left" /> {{ __('site.'.$kind) }}</a><p class="eyebrow article-category">{{ $item->content->category?->label ?? __('site.'.$kind) }}</p><h1 class="page-title">{{ $item->title }}</h1><p class="article-excerpt">{{ $item->excerpt }}</p><div class="article-meta">@if(in_array((string) $item->content->author_id, $profiles, true))<a href="{{ route('site.author',[app()->getLocale(),$item->content->author_id]) }}">{{ __('site.by') }} {{ $item->content->author?->name }}</a>@else<span>{{ __('site.by') }} {{ $item->content->author?->name }}</span>@endif<time @if($item->publicDate()) datetime="{{ $item->publicDate()->toAtomString() }}" @endif>{{ $item->publicDate()?->timezone($site->get('timezone','Asia/Jakarta'))?->translatedFormat($site->get('date_format','d M Y')) }}</time></div>@if($item->content->cover_image)<button class="image-trigger cover-trigger" type="button" data-gallery-src="{{ asset('storage/'.$item->content->cover_image) }}" aria-label="{{ __('site.open_image') }}"><img class="article-cover" src="{{ asset('storage/'.$item->content->cover_image) }}" alt="{{ $item->content->coverAlt() ?: $item->title }}"></button>@endif<div class="prose">{!! \App\Services\ContentRenderer::render($item->body) !!}</div>
@if($kind==='projects')@if($item->content->gallery)<div class="project-gallery">@foreach($item->content->gallery as $image)<button class="image-trigger" type="button" data-gallery-src="{{ asset('storage/'.$image) }}" aria-label="{{ __('site.open_image') }} {{ $loop->iteration }}"><img loading="lazy" src="{{ asset('storage/'.$image) }}" alt="{{ $item->content->galleryAlt($loop->index) ?: $item->title.' — '.$loop->iteration }}"></button>@endforeach</div>@endif@endif
<div class="tags">@foreach($item->content->tags as $tag)<a class="badge" href="{{ route('site.tag',[app()->getLocale(),$tag->slug]) }}">#{{ $tag->label }}</a>@endforeach</div></article>
@if($kind === 'projects')
<aside class="project-sidebar">
    @include('website.project-facts')
    @if($relatedProjects->isNotEmpty())
    <section class="related-projects" aria-labelledby="related-projects-title">
        <p class="eyebrow">{{ __('site.keep_exploring') }}</p>
        <h2 id="related-projects-title">{{ __('site.other_projects') }}</h2>
        @foreach($relatedProjects as $related)
        <a class="related-project" href="{{ route('site.show', [app()->getLocale(), 'projects', $related->slug]) }}">
            @if($related->content->cover_image)
            <img src="{{ asset('storage/'.$related->content->cover_image) }}" alt="" width="120" height="90" loading="lazy">
            @else
            <span class="related-art"><x-site.icon name="layers" /></span>
            @endif
            <span><small>{{ $related->content->category?->label ?? __('site.projects') }}</small><strong>{{ $related->title }}</strong></span>
            <x-site.icon name="arrow-up-right" />
        </a>
        @endforeach
        <a class="text-link" href="{{ route('site.index', [app()->getLocale(), 'projects']) }}">{{ __('site.all_projects') }}<x-site.icon name="arrow-right" /></a>
    </section>
    @endif
</aside>
@endif
</div>
@endsection
