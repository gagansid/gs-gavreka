@extends('website.layout')
@section('content')
@php($featured = $projects->first())
<section class="hero-section">
    @if($featured?->content->cover_image)
        <img class="hero-backdrop" src="{{ asset('storage/'.$featured->content->cover_image) }}" alt="" width="1920" height="1080" fetchpriority="high">
    @else
        <div class="hero-backdrop hero-brand-art" aria-hidden="true"><img src="{{ asset('brand/mark-white.svg') }}" alt="" width="360" height="360"></div>
    @endif
    <div class="site-container hero">
        <div class="hero-copy">
            <p class="eyebrow"><span class="eyebrow-line"></span>{{ __('site.hero_label') }}</p>
            <h1>{!! nl2br(e($site->get('hero_title_'.app()->getLocale(), __('site.hero_title')))) !!}</h1>
            <p class="hero-desc">{{ $site->get('hero_desc_'.app()->getLocale(), __('site.hero_desc')) }}</p>
            <div class="hero-actions">
                <a class="button" href="{{ route('site.index', [app()->getLocale(), 'projects']) }}">{{ __('site.explore') }}<x-site.icon name="arrow-right" /></a>
                <a class="button button-outline" href="{{ route('site.contact', app()->getLocale()) }}">{{ __('site.start_conversation') }}<x-site.icon name="arrow-up-right" /></a>
            </div>
            <p class="hero-note"><span class="note-line"></span>{{ $site->get('tagline_'.app()->getLocale(), __('site.tagline')) }}</p>
        </div>

    </div>
</section>
<section class="discovery-section" aria-label="{{ __('site.explore_label') }}">
    <div class="site-container discovery-grid">
        @foreach([['projects', 'layers', route('site.index', [app()->getLocale(), 'projects'])], ['blog', 'book', route('site.index', [app()->getLocale(), 'blog'])], ['about', 'message', route('site.page', [app()->getLocale(), 'about'])]] as [$key, $icon, $url])
            <a class="discovery-item" href="{{ $url }}"><span class="icon-box"><x-site.icon :name="$icon" /></span><span><strong>{{ __('site.discover_'.$key) }}</strong><span>{{ __('site.discover_'.$key.'_desc') }}</span></span><x-site.icon class="discovery-arrow" /></a>
        @endforeach
    </div>
</section>
<section class="section section-tinted">
    <div class="site-container">
        <div class="section-heading"><div><p class="eyebrow">{{ __('site.projects') }}</p><h2>{{ __('site.latest_projects') }}</h2><p class="section-desc">{{ __('site.projects_intro') }}</p></div><a class="text-link" href="{{ route('site.index', [app()->getLocale(), 'projects']) }}">{{ __('site.all_projects') }}<x-site.icon name="arrow-right" /></a></div>
        @include('website.cards', ['items' => $projects, 'kind' => 'projects'])
    </div>
</section>
<section class="section site-container">
    <div class="section-heading"><div><p class="eyebrow">{{ __('site.blog') }}</p><h2>{{ __('site.latest_posts') }}</h2><p class="section-desc">{{ __('site.posts_intro') }}</p></div><a class="text-link" href="{{ route('site.index', [app()->getLocale(), 'blog']) }}">{{ __('site.all_posts') }}<x-site.icon name="arrow-right" /></a></div>
    @include('website.cards', ['items' => $posts, 'kind' => 'blog'])
</section>
<section class="site-container cta">
    <div class="cta-copy"><p class="eyebrow">{{ __('site.cta_label') }}</p><h2>{{ __('site.contact_heading') }}</h2><p>{{ __('site.contact_desc') }}</p></div>
    <a class="button" href="{{ route('site.contact', app()->getLocale()) }}">{{ __('site.start_conversation') }}<x-site.icon /></a>
</section>
@endsection
