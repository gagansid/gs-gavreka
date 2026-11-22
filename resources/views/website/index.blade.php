@extends('website.layout')
@section('title', \App\Support\Seo::title(__('site.'.$kind)))
@section('content')
@php
    $locale = app()->getLocale();
    $filtered = request()->filled('q') || request()->filled('category') || request()->filled('tag');
    $collectionEmpty = ! $filtered && $items->total() === 0;
    $other = $kind === 'blog' ? 'projects' : 'blog';
    $activeCategory = request()->filled('category') ? $categories->firstWhere('slug', request('category')) : null;
    $activeTag = request()->filled('tag') ? \App\Models\Tag::where('slug', request('tag'))->first() : null;
@endphp
<x-site.page-header :breadcrumbs="[[$site->get('site_name', 'Gavreka'), route('site.home', $locale)], [__('site.'.$kind), null]]" :eyebrow="$site->get('site_name', 'Gavreka').' / '.__('site.'.$kind)" :title="__('site.'.$kind)" :lead="__('site.'.($kind === 'projects' ? 'projects_intro' : 'posts_intro'))" title-dot />
<section class="section section-tight">
    <div class="site-container">
        @if($collectionEmpty)
            <x-site.empty-state :icon="$kind === 'blog' ? 'book' : 'layers'" :title="__('site.empty_'.$kind)" :description="__('site.empty_desc')">
                <x-site.button :href="route('site.index', [$locale, $other])" variant="secondary" icon="arrow-right">{{ __('site.explore_'.$other) }}</x-site.button>
            </x-site.empty-state>
        @else
            <form class="toolbar" method="get" role="search" novalidate data-validate>
                <div class="toolbar-search">
                    <label class="field-label" for="list-q">{{ __('site.search_label') }}</label>
                    <x-site.search-field id="list-q" :value="request('q')" :placeholder="__('site.search')" maxlength="150" />
                </div>
                <div class="toolbar-select">
                    <label class="field-label" for="list-category">{{ __('site.category_label') }}</label>
                    <select id="list-category" name="category">
                        <option value="">{{ __('site.all_categories') }}</option>
                        @foreach($categories as $category)<option value="{{ $category->slug }}" @selected(request('category') === $category->slug)>{{ $category->label }}</option>@endforeach
                    </select>
                </div>
                @if(request()->filled('tag'))<input type="hidden" name="tag" value="{{ request('tag') }}">@endif
                <x-site.button type="submit" icon-start="search">{{ __('site.search_button') }}</x-site.button>
            </form>
            <div class="results-bar">
                <p class="results-count" role="status">{{ trans_choice('site.count_'.$kind, $items->total(), ['count' => number_format($items->total(), 0, ',', '.')]) }}</p>
                @if($filtered)
                    <div class="active-filters">
                        <span class="sr-only">{{ __('site.active_filters') }}</span>
                        @if(request()->filled('q'))<span class="filter-chip">“{{ request('q') }}”<a href="{{ request()->fullUrlWithoutQuery(['q', 'page']) }}" aria-label="{{ __('site.remove_filter', ['label' => request('q')]) }}"><x-site.icon name="close" /></a></span>@endif
                        @if($activeCategory)<span class="filter-chip">{{ $activeCategory->label }}<a href="{{ request()->fullUrlWithoutQuery(['category', 'page']) }}" aria-label="{{ __('site.remove_filter', ['label' => $activeCategory->label]) }}"><x-site.icon name="close" /></a></span>@endif
                        @if($activeTag)<span class="filter-chip">#{{ $activeTag->label }}<a href="{{ request()->fullUrlWithoutQuery(['tag', 'page']) }}" aria-label="{{ __('site.remove_filter', ['label' => $activeTag->label]) }}"><x-site.icon name="close" /></a></span>@endif
                        <a class="text-link" href="{{ route('site.index', [$locale, $kind]) }}">{{ __('site.reset_search') }}</a>
                    </div>
                @endif
            </div>
            <h2 class="sr-only">{{ __('site.'.$kind) }}</h2>
            @if($items->isEmpty())
                <x-site.empty-state icon="search" heading="h3" :title="__('site.no_results')" :description="__('site.no_results_desc')">
                    <x-site.button :href="route('site.index', [$locale, $kind])" variant="secondary" icon-start="x-circle">{{ __('site.reset_search') }}</x-site.button>
                </x-site.empty-state>
            @else
                <x-site.card-grid :items="$items" :kind="$kind" />
                {{ $items->links('website.pagination') }}
            @endif
        @endif
    </div>
</section>
@endsection
