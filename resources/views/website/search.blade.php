@extends('website.layout')
@section('title', \App\Support\Seo::title($term !== '' ? __('site.search_results_for', ['term' => $term]) : __('site.search_page')))
@section('robots', 'noindex, follow')
@section('content')
<section class="site-container section">
    <div class="page-intro"><p class="eyebrow">{{ \Illuminate\Support\Str::upper(\App\Support\Seo::siteName()) }} / {{ __('site.search_page') }}</p><h1 class="page-title">{{ __('site.search_page') }}<span class="title-dot">.</span></h1><p class="section-desc">{{ __('site.search_intro') }}</p></div>
    <form class="search-form search-form-global" method="get" role="search" action="{{ route('site.search', app()->getLocale()) }}">
        <div class="search-field"><label for="site-search-query">{{ __('site.search_label') }}</label><input id="site-search-query" type="search" name="q" value="{{ $term }}" placeholder="{{ __('site.search_global_placeholder') }}" minlength="2" maxlength="150" required @error('q') aria-invalid="true" aria-describedby="site-search-error" @enderror></div>
        <button class="button" type="submit"><x-site.icon name="search" />{{ __('site.search_button') }}</button>
        @error('q')<small class="field-error" id="site-search-error">{{ $message }}</small>@enderror
    </form>
    @if($results === null)
        @if($term !== '')<p class="search-summary" role="status">{{ __('site.search_too_short') }}</p>@endif
    @else
        <div class="search-summary" role="status"><span>{{ __('site.results_count', ['count' => $results->total()]) }}</span></div>
        @if($results->isEmpty())
            <div class="empty-state"><span class="icon-box"><x-site.icon name="search" /></span><div><h3>{{ __('site.search_empty') }}</h3><p>{{ __('site.search_empty_desc') }}</p></div></div>
        @else
            @include('website.cards', ['items' => $results, 'kind' => 'blog'])
            <div class="pagination">{{ $results->links('website.pagination') }}</div>
        @endif
    @endif
</section>
@endsection
