@extends('website.layout')
@section('title', \App\Support\Seo::title($page->seo_title ?: $page->title))
@section('description', (string) ($page->seo_description ?: \App\Support\Seo::description()))
@php($seo = ($preview ?? false) ? [] : \App\Support\Seo::page($page))
@section('content')
@if($preview ?? false)<div class="site-container notice" role="status">{{ __('editor.preview_notice') }}</div>@endif
<section @class(['site-container section information-page', 'about-page' => $code === 'about'])>
    <header class="information-heading">
        <p class="eyebrow">{{ $site->get('site_name', 'Gavreka') }}@if($code === 'about') / {{ __('site.about') }}@endif</p>
        <h1 class="page-title">{{ $page->title }}</h1>
        @if($code === 'about')<p class="about-lead">{{ $site->get('tagline_'.app()->getLocale(), __('site.tagline')) }}</p>@endif
    </header>
    <div class="information-layout">
        <div class="prose information-copy">@if($page->body){!! \App\Services\ContentRenderer::render($page->body) !!}@else<p>{{ __('site.page_empty') }}</p>@endif
            @if($code === 'privacy' && config('analytics.enabled'))
                <h2>{{ __('site.analytics_privacy_title') }}</h2>
                <p>{{ __('site.analytics_privacy') }}</p>
                <p>{{ __('site.analytics_retention', ['days' => max(1, min(3650, (int) $site->get('analytics_retention_days', 90)))]) }}</p>
            @endif
            @if($code === 'privacy' && (app(\App\Services\Turnstile::class)->enabled('contact') || app(\App\Services\Turnstile::class)->enabled('login')))
                <h2>{{ __('turnstile.privacy_title') }}</h2>
                <p>{{ __('turnstile.privacy') }}</p>
            @endif
        </div>
        @if($code === 'about')
            <div class="about-identity" aria-hidden="true"><img src="{{ asset('brand/mark-white.svg') }}" alt="" width="112" height="112"><span>{{ $site->get('site_name', 'Gavreka') }}</span></div>
        @else
            <aside class="information-aside"><h2>{{ __('site.explore_label') }}</h2><a class="text-link" href="{{ route('site.page', [app()->getLocale(), 'about']) }}">{{ __('site.about') }}<x-site.icon name="arrow-right" /></a><a class="text-link" href="{{ route('site.contact', app()->getLocale()) }}">{{ __('site.contact') }}<x-site.icon /></a></aside>
        @endif
    </div>
    @if($code === 'about')
    <div class="about-paths">
        @foreach(['projects' => 'layers', 'blog' => 'book'] as $destination => $icon)
        <a href="{{ route('site.index', [app()->getLocale(), $destination]) }}"><span class="icon-box"><x-site.icon :name="$icon" /></span><div><h2>{{ __('site.discover_'.$destination) }}</h2><p>{{ __('site.discover_'.$destination.'_desc') }}</p></div><x-site.icon name="arrow-up-right" /></a>
        @endforeach
    </div>
    @endif
</section>
@endsection
