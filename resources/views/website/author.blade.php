@extends('website.layout')
@section('title', \App\Support\Seo::title($author->name))
@section('content')
@php
    $locale = app()->getLocale();
    $links = collect(['website' => ['globe', __('site.website')], 'github' => ['github', 'GitHub'], 'linkedin' => ['linkedin', 'LinkedIn']])->filter(fn ($meta, $field) => filled($author->$field) && preg_match('#^https?://#i', trim((string) $author->$field)));
@endphp
<header class="page-header">
    <div class="site-container">
        <div class="page-header-inner">
            <x-site.breadcrumbs :items="[[$site->get('site_name', 'Gavreka'), route('site.home', $locale)], [__('site.author'), null], [$author->name, null]]" />
            <div class="profile">
                <x-site.avatar :user="$author" size="xl" />
                <div class="profile-text">
                    <p class="eyebrow">{{ __('site.author') }}</p>
                    <h1>{{ $author->name }}</h1>
                    @if($author->bio)<p class="profile-bio">{{ $author->bio }}</p>@endif
                    <div class="profile-stats">
                        <x-site.badge tone="brand" icon="layers">{{ trans_choice('site.count_projects', $projects->total(), ['count' => $projects->total()]) }}</x-site.badge>
                        <x-site.badge tone="brand" icon="book">{{ trans_choice('site.count_blog', $posts->total(), ['count' => $posts->total()]) }}</x-site.badge>
                    </div>
                    @if($links->isNotEmpty())
                        <div class="profile-links">
                            @foreach($links as $field => [$icon, $label])
                                <x-site.icon-button :href="$author->$field" :icon="$icon" :label="$label" tone="secondary" rel="noopener noreferrer" />
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</header>
<section class="section section-tight">
    <div class="site-container page-sections">
        @if($projects->total() > 0)
            <section aria-labelledby="author-projects">
                <x-site.section-heading id="author-projects" :title="__('site.projects').' ('.$projects->total().')'" />
                <x-site.card-grid :items="$projects" kind="projects" :horizontal-single="false" />
                {{ $projects->links('website.pagination') }}
            </section>
        @endif
        @if($posts->total() > 0)
            <section aria-labelledby="author-posts">
                <x-site.section-heading id="author-posts" :title="__('site.blog').' ('.$posts->total().')'" />
                <x-site.card-grid :items="$posts" kind="blog" :horizontal-single="false" />
                {{ $posts->links('website.pagination') }}
            </section>
        @endif
    </div>
</section>
@endsection
