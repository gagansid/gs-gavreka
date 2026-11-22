@extends('website.layout')
@section('title', \App\Support\Seo::title('#'.$tag->label))
@section('content')
@php
    $locale = app()->getLocale();
    $summary = collect([
        trans_choice('site.count_projects', $projects->total(), ['count' => $projects->total()]),
        trans_choice('site.count_blog', $posts->total(), ['count' => $posts->total()]),
    ])->join(' · ');
@endphp
<x-site.page-header :breadcrumbs="[[$site->get('site_name', 'Gavreka'), route('site.home', $locale)], [__('site.tag'), null], ['#'.$tag->label, null]]" :eyebrow="__('site.tag')" :title="'#'.$tag->label" :lead="$summary" />
<section class="section section-tight">
    <div class="site-container page-sections">
        @if($projects->total() === 0 && $posts->total() === 0)
            <x-site.empty-state icon="tag" :title="__('site.empty')" :description="__('site.empty_desc')">
                <x-site.button :href="route('site.index', [$locale, 'projects'])" variant="secondary" icon="arrow-right">{{ __('site.explore_projects') }}</x-site.button>
            </x-site.empty-state>
        @endif
        @if($projects->total() > 0)
            <section aria-labelledby="tag-projects">
                <x-site.section-heading id="tag-projects" :title="__('site.projects').' ('.$projects->total().')'" />
                <x-site.card-grid :items="$projects" kind="projects" :horizontal-single="false" />
                {{ $projects->links('website.pagination') }}
            </section>
        @endif
        @if($posts->total() > 0)
            <section aria-labelledby="tag-posts">
                <x-site.section-heading id="tag-posts" :title="__('site.blog').' ('.$posts->total().')'" />
                <x-site.card-grid :items="$posts" kind="blog" :horizontal-single="false" />
                {{ $posts->links('website.pagination') }}
            </section>
        @endif
    </div>
</section>
@endsection
