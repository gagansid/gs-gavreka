@extends('website.layout')
@section('title', \App\Support\Seo::title($page->seo_title ?: $page->title))
@section('description', (string) ($page->seo_description ?: \App\Support\Seo::description()))
@php $seo = ($preview ?? false) ? [] : \App\Support\Seo::page($page); @endphp
@section('content')
@php
    $locale = app()->getLocale();
    $siteName = $site->get('site_name', 'Gavreka');
    $doc = \App\Services\ContentRenderer::document($page->body);
    $turnstile = app(\App\Services\Turnstile::class);
    $isLegalPage = in_array($code, \App\Models\Page::LEGAL_CODES, true);
    $legalLinks = $isLegalPage ? \App\Support\LegalPages::links($locale) : [];
@endphp
@if($preview ?? false)<x-site.preview-banner />@endif
<x-site.page-header :breadcrumbs="[[$siteName, route('site.home', $locale)], [$page->title, null]]" :eyebrow="$code === 'about' ? $siteName.' / '.__('site.about') : ($isLegalPage ? $siteName.' / '.__('site.legal') : $siteName)" :title="$page->title" :lead="$code === 'about' ? $site->get('tagline_'.$locale, __('site.tagline')) : null" />
<section class="section section-tight">
    <div class="site-container">
        <div class="split">
            <div class="split-main">
                <x-site.toc :items="$doc['toc']" variant="details" />
                @if($doc['html'] !== '' || $code === 'privacy')
                    <div class="prose" data-media-scope>
                        @if($doc['html'] === '')<p>{{ __('site.page_empty') }}</p>@endif
                        {!! $doc['html'] !!}
                        @if($code === 'privacy' && config('analytics.enabled'))
                            <h2>{{ __('site.analytics_privacy_title') }}</h2>
                            <p>{{ __('site.analytics_privacy') }}</p>
                            <p>{{ __('site.analytics_retention', ['days' => max(1, min(3650, (int) $site->get('analytics_retention_days', 90)))]) }}</p>
                        @endif
                        @if($code === 'privacy' && ($turnstile->enabled('contact') || $turnstile->enabled('login')))
                            <h2>{{ __('turnstile.privacy_title') }}</h2>
                            <p>{{ __('turnstile.privacy') }}</p>
                        @endif
                        @if($code === 'privacy')
                            <h2>{{ __('site.video_privacy_title') }}</h2>
                            <p>{{ __('site.video_privacy') }}</p>
                        @endif
                    </div>
                @else
                    <x-site.empty-state icon="book" :title="__('site.page_empty')" :description="__('site.page_empty_desc')">
                        <x-site.button :href="route('site.home', $locale)" variant="secondary" icon-start="arrow-left">{{ __('site.back_home') }}</x-site.button>
                    </x-site.empty-state>
                @endif
            </div>
            <aside class="split-aside" aria-label="{{ __('site.explore_label') }}">
                <div class="sticky-aside">
                    @if($code === 'about')
                        <div class="identity-card on-dark" aria-hidden="true">
                            @if($site->get('logo'))
                                <img src="{{ asset('storage/'.$site->get('logo')) }}" alt="" width="96" height="96" style="object-fit:contain">
                            @elseif(\App\Support\Brand::isDefaultIdentity($siteName))
                                <img src="{{ asset('brand/mark-white.svg') }}" alt="" width="96" height="96">
                            @endif
                            <span class="identity-name">{{ $siteName }}</span>
                            <p class="identity-tagline">{{ $site->get('tagline_'.$locale, __('site.tagline')) }}</p>
                        </div>
                    @else
                        <x-site.toc :items="$doc['toc']" />
                        @if($isLegalPage && count($legalLinks) > 1)
                            <nav class="aside-card" aria-labelledby="aside-legal-title">
                                <h2 class="aside-card-title" id="aside-legal-title">{{ __('site.legal_docs') }}</h2>
                                <ul class="aside-links">
                                    @foreach($legalLinks as $legalLink)
                                        <li><a class="aside-link" href="{{ $legalLink['url'] }}" @if($legalLink['code'] === $code) aria-current="page" @endif><x-site.icon name="book" />{{ $legalLink['title'] }}<x-site.icon name="chevron-right" /></a></li>
                                    @endforeach
                                </ul>
                            </nav>
                        @endif
                        <nav class="aside-card" aria-labelledby="aside-explore-title">
                            <h2 class="aside-card-title" id="aside-explore-title">{{ __('site.explore_label') }}</h2>
                            <ul class="aside-links">
                                <li><a class="aside-link" href="{{ \App\Support\LegalPages::systemUrl('about', $locale) }}"><x-site.icon name="message" />{{ __('site.about') }}<x-site.icon name="chevron-right" /></a></li>
                                <li><a class="aside-link" href="{{ route('site.index', [$locale, 'projects']) }}"><x-site.icon name="layers" />{{ __('site.projects') }}<x-site.icon name="chevron-right" /></a></li>
                                <li><a class="aside-link" href="{{ route('site.index', [$locale, 'blog']) }}"><x-site.icon name="book" />{{ __('site.blog') }}<x-site.icon name="chevron-right" /></a></li>
                                <li><a class="aside-link" href="{{ route('site.contact', $locale) }}"><x-site.icon name="mail" />{{ __('site.contact') }}<x-site.icon name="chevron-right" /></a></li>
                            </ul>
                        </nav>
                        <div class="cta-card">
                            <h2 class="cta-card-title">{{ __('site.cta_label') }}</h2>
                            <p>{{ __('site.contact_desc') }}</p>
                            <x-site.button :href="route('site.contact', $locale)" icon="arrow-up-right" block>{{ __('site.start_conversation') }}</x-site.button>
                        </div>
                    @endif
                </div>
            </aside>
        </div>
        @if($code === 'about')
            <div class="page-tiles">
                <div class="tile-grid">
                    <x-site.tile :href="route('site.index', [$locale, 'projects'])" icon="layers" :title="__('site.discover_projects')" :description="__('site.discover_projects_desc')" />
                    <x-site.tile :href="route('site.index', [$locale, 'blog'])" icon="book" :title="__('site.discover_blog')" :description="__('site.discover_blog_desc')" />
                </div>
            </div>
        @endif
    </div>
</section>
@endsection
