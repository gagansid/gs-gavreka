@extends('website.layout')
@section('title', \App\Support\Seo::title($term !== '' ? __('site.search_results_for', ['term' => $term]) : __('site.search_page')))
@section('robots', 'noindex, follow')
@section('content')
@php
    $locale = app()->getLocale();
    $type = $type ?? null;
    $counts = $counts ?? null;
    $tooShort = $term !== '' && $results === null && ! $errors->has('q');
    $searchError = $errors->first('q') ?: ($tooShort ? __('site.search_too_short') : null);
    $filterUrl = fn (?string $value) => route('site.search', array_filter([$locale, 'q' => $term, 'type' => $value]));
@endphp
<x-site.page-header :breadcrumbs="[[$site->get('site_name', 'Gavreka'), route('site.home', $locale)], [__('site.search_page'), null]]" :eyebrow="\Illuminate\Support\Str::upper(\App\Support\Seo::siteName()).' / '.__('site.search_page')" :title="__('site.search_page')" :lead="__('site.search_intro')" title-dot>
    <form class="search-hero" method="get" role="search" action="{{ route('site.search', $locale) }}" novalidate data-validate>
        <label class="sr-only" for="site-search-query">{{ __('site.search_label') }}</label>
        <x-site.search-field id="site-search-query" :value="$term" :placeholder="__('site.search_global_placeholder')" :invalid="(bool) $searchError" describedby="site-search-error" maxlength="150" data-rules="required|min" data-min="2" data-trim data-msg-required="{{ __('site.search_too_short') }}" data-msg-min="{{ __('site.search_too_short') }}" />
        @if($type)<input type="hidden" name="type" value="{{ $type }}">@endif
        <x-site.button type="submit" icon-start="search">{{ __('site.search_button') }}</x-site.button>
        <p class="field-error" id="site-search-error" data-field-error @if(! $searchError) hidden @endif><x-site.icon name="alert-circle" /><span>{{ $searchError }}</span></p>
    </form>
</x-site.page-header>
<section class="section section-tight" aria-labelledby="search-results">
    <div class="site-container">
        @if($results === null)
            <h2 class="sr-only" id="search-results">{{ __('site.explore_label') }}</h2>
            <div class="tile-grid">
                <x-site.tile :href="route('site.index', [$locale, 'projects'])" icon="layers" :title="__('site.discover_projects')" :description="__('site.discover_projects_desc')" />
                <x-site.tile :href="route('site.index', [$locale, 'blog'])" icon="book" :title="__('site.discover_blog')" :description="__('site.discover_blog_desc')" />
                <x-site.tile :href="route('site.page', [$locale, 'about'])" icon="message" :title="__('site.discover_about')" :description="__('site.discover_about_desc')" />
            </div>
        @else
            <div class="results-bar">
                <p class="results-count" role="status">{{ __('site.results_for', ['count' => number_format($results->total(), 0, ',', '.'), 'term' => $term]) }}</p>
                @if($counts)
                    <div class="segmented" role="group" aria-label="{{ __('site.type_filter') }}">
                        @foreach([null => 'type_all', 'blog' => 'blog', 'projects' => 'projects'] as $value => $labelKey)
                            <a @class(['segment', 'is-selected' => $type === ($value ?: null)]) href="{{ $filterUrl($value ?: null) }}" @if($type === ($value ?: null)) aria-current="page" @endif>{{ __('site.'.$labelKey) }} <span class="segment-count">{{ $counts[$value ?: 'all'] }}</span></a>
                        @endforeach
                    </div>
                @endif
            </div>
            <h2 class="sr-only" id="search-results">{{ __('site.search_results_heading') }}</h2>
            @if($results->isEmpty())
                <x-site.empty-state icon="search" heading="h3" :title="__('site.search_empty')" :description="__('site.search_empty_desc')">
                    <x-site.button :href="route('site.index', [$locale, 'projects'])" variant="secondary" icon="arrow-right">{{ __('site.explore_projects') }}</x-site.button>
                    <x-site.button :href="route('site.index', [$locale, 'blog'])" variant="secondary" icon="arrow-right">{{ __('site.explore_blog') }}</x-site.button>
                </x-site.empty-state>
            @else
                <x-site.card-grid :items="$results" kind="blog" show-type :term="$term" :horizontal-single="false" />
                {{ $results->links('website.pagination') }}
            @endif
        @endif
    </div>
</section>
@endsection
