@extends('website.layout')
@section('content')
@php
    $locale = app()->getLocale();
    $featured = $projects->first();
    $cover = $featured?->content->cover_image ? asset('storage/'.$featured->content->cover_image) : null;
@endphp
<section class="hero on-dark" aria-labelledby="hero-title">
    <div class="site-container hero-inner">
        <div class="hero-copy">
            <p class="eyebrow"><span class="eyebrow-line" aria-hidden="true"></span>{{ __('site.hero_label') }}</p>
            <h1 id="hero-title">{!! nl2br(e($site->get('hero_title_'.$locale, __('site.hero_title')))) !!}</h1>
            <p class="hero-lead">{{ $site->get('hero_desc_'.$locale, __('site.hero_desc')) }}</p>
            <div class="hero-actions">
                <x-site.button :href="route('site.index', [$locale, 'projects'])" variant="inverse" icon="arrow-right">{{ __('site.explore') }}</x-site.button>
                <x-site.button :href="route('site.contact', $locale)" variant="inverse-outline" icon="arrow-up-right">{{ __('site.start_conversation') }}</x-site.button>
            </div>
            <p class="hero-note"><span class="eyebrow-line" aria-hidden="true"></span>{{ $site->get('tagline_'.$locale, __('site.tagline')) }}</p>
        </div>
        <div class="hero-media">
            @if($featured)
                <a class="spotlight" href="{{ route('site.show', [$locale, 'projects', $featured->slug]) }}">
                    <x-site.media-frame :src="$cover" dark priority />
                    <span class="spotlight-caption"><span class="spotlight-label">{{ __('site.work_spotlight') }}</span><span class="spotlight-title">{{ $featured->title }}</span><x-site.icon name="arrow-right" /></span>
                </a>
            @else
                <div class="hero-art" aria-hidden="true">
                    @if($site->get('logo'))
                        <img src="{{ asset('storage/'.$site->get('logo')) }}" alt="" width="200" height="200" style="object-fit:contain">
                    @else
                        <img src="{{ asset('brand/mark-white.svg') }}" alt="" width="200" height="200">
                    @endif
                </div>
            @endif
        </div>
    </div>
</section>

<section class="discovery" aria-label="{{ __('site.explore_label') }}">
    <div class="site-container tile-grid">
        <x-site.tile :href="route('site.index', [$locale, 'projects'])" icon="layers" :title="__('site.discover_projects')" :description="__('site.discover_projects_desc')" />
        <x-site.tile :href="route('site.index', [$locale, 'blog'])" icon="book" :title="__('site.discover_blog')" :description="__('site.discover_blog_desc')" />
        <x-site.tile :href="\App\Support\LegalPages::systemUrl('about', $locale)" icon="message" :title="__('site.discover_about')" :description="__('site.discover_about_desc')" />
    </div>
</section>

<section class="section section-tinted" aria-labelledby="home-projects">
    <div class="site-container">
        <x-site.section-heading id="home-projects" :eyebrow="__('site.projects')" :title="__('site.latest_projects')" :description="__('site.projects_intro')" :link="route('site.index', [$locale, 'projects'])" :link-label="__('site.all_projects')" />
        @if($projects->isNotEmpty())
            <x-site.card-grid :items="$projects" kind="projects" />
        @else
            <x-site.empty-state icon="layers" heading="h3" :title="__('site.empty_projects')" :description="__('site.empty_desc')" />
        @endif
    </div>
</section>

@if($posts->isNotEmpty())
<section class="section" aria-labelledby="home-posts">
    <div class="site-container">
        <x-site.section-heading id="home-posts" :eyebrow="__('site.blog')" :title="__('site.latest_posts')" :description="__('site.posts_intro')" :link="route('site.index', [$locale, 'blog'])" :link-label="__('site.all_posts')" />
        <x-site.card-grid :items="$posts" kind="blog" />
    </div>
</section>
@endif

@if(($testimonials ?? collect())->isNotEmpty())
<section @class(['section', 'section-tinted' => $posts->isNotEmpty()]) aria-labelledby="home-testimonials">
    <div class="site-container">
        <x-site.section-heading id="home-testimonials" :eyebrow="__('site.testimonials_eyebrow')" :title="__('site.testimonials_title')" :description="__('site.testimonials_desc')" />
        <div class="testimonial-grid" data-count="{{ min(3, $testimonials->count()) }}">
            @foreach($testimonials as $testimonial)
                <x-site.testimonial-card :testimonial="$testimonial" />
            @endforeach
        </div>
    </div>
</section>
@endif

<section @class(['section', 'section-tight' => $posts->isNotEmpty() || ($testimonials ?? collect())->isNotEmpty()]) aria-labelledby="home-cta">
    <div class="site-container">
        <div class="cta-band on-dark">
            <div>
                <p class="eyebrow">{{ __('site.cta_label') }}</p>
                <h2 id="home-cta">{{ __('site.contact_heading') }}</h2>
                <p>{{ __('site.contact_desc') }}</p>
            </div>
            <x-site.button :href="route('site.contact', $locale)" variant="inverse" icon="arrow-up-right">{{ __('site.start_conversation') }}</x-site.button>
        </div>
    </div>
</section>
@endsection
