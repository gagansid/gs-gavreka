@extends('website.layout')
@section('title', \App\Support\Seo::title(__('site.'.$kind)))
@section('content')
<section class="site-container section">
    <div class="page-intro"><p class="eyebrow">GAVREKA / {{ __('site.'.$kind) }}</p><h1 class="page-title">{{ __('site.'.$kind) }}<span class="title-dot">.</span></h1><p class="section-desc">{{ __('site.'.($kind === 'projects' ? 'projects_intro' : 'posts_intro')) }}</p></div>
    <form class="search-form" method="get" role="search">
        <div class="search-field"><label for="search-query">{{ __('site.search_label') }}</label><input id="search-query" type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('site.search') }}" maxlength="150"></div>
        <div class="category-field"><label for="search-category">{{ __('site.category_label') }}</label><select id="search-category" name="category"><option value="">{{ __('site.all_categories') }}</option>@foreach($categories as $category)<option value="{{ $category->slug }}" @selected(request('category') === $category->slug)>{{ $category->label }}</option>@endforeach</select></div>
        @if(request()->filled('tag'))<input type="hidden" name="tag" value="{{ request('tag') }}">@endif
        <button class="button" type="submit"><x-site.icon name="search" />{{ __('site.search_button') }}</button>
    </form>
    <div class="search-summary"><span>{{ __('site.results_count', ['count' => $items->total()]) }}</span>@if(request()->filled('q') || request()->filled('category') || request()->filled('tag'))<a class="text-link" href="{{ route('site.index', [app()->getLocale(), $kind]) }}">{{ __('site.reset_search') }}<x-site.icon name="close" /></a>@endif</div>
    @include('website.cards', ['items' => $items])
    <div class="pagination">{{ $items->links('website.pagination') }}</div>
</section>
@endsection
