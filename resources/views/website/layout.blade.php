<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<script>document.documentElement.classList.add('js')</script>
@php
    $seoMeta = $seo ?? [];
    $alternates = \App\Support\Seo::alternates($translations ?? null, $kind ?? null, $alternateLocales ?? null, $alternateLinks ?? null);
    $locale = app()->getLocale();
    $siteName = $site->get('site_name', 'Gavreka');
@endphp
<title>@yield('title', \App\Support\Seo::title())</title>
<meta name="description" content="@yield('description', \App\Support\Seo::description())">
@hasSection('robots')<meta name="robots" content="@yield('robots')">@endif
<meta property="og:site_name" content="{{ \App\Support\Seo::siteName() }}"><meta property="og:title" content="@yield('title', \App\Support\Seo::title())"><meta property="og:description" content="@yield('description', \App\Support\Seo::description())"><meta property="og:type" content="{{ $seoMeta['type'] ?? 'website' }}"><meta property="og:url" content="{{ url()->current() }}">
<meta property="og:image" content="{{ $seoMeta['image'] ?? \App\Support\Seo::defaultImage() }}"><meta property="og:locale" content="{{ \App\Support\Seo::ogLocale(app()->getLocale()) }}">@foreach(array_diff(array_keys($alternates), [app()->getLocale(), 'x-default']) as $language)<meta property="og:locale:alternate" content="{{ \App\Support\Seo::ogLocale($language) }}">@endforeach
@if(!empty($seoMeta['published_time']))<meta property="article:published_time" content="{{ $seoMeta['published_time'] }}">@endif @if(!empty($seoMeta['modified_time']))<meta property="article:modified_time" content="{{ $seoMeta['modified_time'] }}">@endif @if(!empty($seoMeta['section']))<meta property="article:section" content="{{ $seoMeta['section'] }}">@endif @foreach($seoMeta['tags'] ?? [] as $articleTag)<meta property="article:tag" content="{{ $articleTag }}">@endforeach
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:title" content="@yield('title', \App\Support\Seo::title())"><meta name="twitter:description" content="@yield('description', \App\Support\Seo::description())"><meta name="twitter:image" content="{{ $seoMeta['image'] ?? \App\Support\Seo::defaultImage() }}">
<link rel="apple-touch-icon" href="{{ asset('brand/icon-180.png') }}"><link rel="canonical" href="{{ url()->current() }}"><link rel="icon" href="{{ \App\Support\Favicon::url() }}" type="{{ \App\Support\Favicon::type() }}">
<link rel="alternate" type="application/rss+xml" title="{{ \App\Support\Seo::siteName() }} — {{ __('site.blog') }}" href="{{ route('site.feed', app()->getLocale()) }}">
@foreach($alternates as $language => $href)<link rel="alternate" hreflang="{{ $language }}" href="{{ $href }}">@endforeach
<script type="application/ld+json">{!! \App\Support\Seo::json(\App\Support\Seo::organization()) !!}</script>
@if(!empty($seoMeta['json_ld']))<script type="application/ld+json">{!! \App\Support\Seo::json($seoMeta['json_ld']) !!}</script>@endif
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Montserrat:wght@600;700&display=swap" rel="stylesheet">
@vite(['resources/css/app.css', 'resources/js/app.js'])
<style>:root{--brand:{{ \App\Support\Color::publicBrand($site->get('public_primary_color')) }};}</style>
</head>
<body class="public-site">
<a class="skip-link" href="#main">{{ __('site.skip') }}</a>
@php($headerLinks = app(\App\Services\NavigationMenu::class)->items('header'))
<header class="site-header" data-site-header>
    <div class="site-container header-bar">
        <a class="brand" href="{{ route('site.home', $locale) }}"><img src="{{ $site->get('logo') ? asset('storage/'.$site->get('logo')) : asset('brand/logo.svg') }}" alt="{{ $siteName }}" width="200" height="48"></a>
        <nav class="site-nav" aria-label="{{ __('site.navigation') }}" data-site-nav>
            <ul class="nav-links">
                @foreach($headerLinks as $link)
                    <li><a href="{{ $link->href }}" @class(['nav-link', 'is-external' => $link->external]) @if($link->active) aria-current="page" @endif @if($link->new_tab) target="_blank" @endif @if($link->external) rel="noopener noreferrer" @endif>{{ $link->label }}</a></li>
                @endforeach
            </ul>
        </nav>
        <div class="header-tools">
            <x-site.icon-button :href="route('site.search', $locale)" icon="search" :label="__('site.search_open')" />
            @include('website.partials.locale-switch')
            <x-site.button class="header-cta" :href="route('site.contact', $locale)" icon="arrow-up-right" :current="request()->routeIs('site.contact')">{{ __('site.contact') }}</x-site.button>
            <button class="btn btn-secondary menu-toggle" type="button" aria-expanded="false" aria-controls="site-menu" data-menu-toggle><x-site.icon name="menu" class="menu-icon-open" /><x-site.icon name="close" class="menu-icon-close" /><span data-menu-label data-open-label="{{ __('site.menu') }}" data-close-label="{{ __('site.menu_close') }}">{{ __('site.menu') }}</span></button>
        </div>
    </div>
    <div class="mobile-menu" id="site-menu" data-mobile-menu>
        <div class="site-container mobile-menu-inner">
            <nav aria-label="{{ __('site.navigation') }}">
                <ul class="mobile-links">
                    @foreach($headerLinks as $link)
                        <li><a href="{{ $link->href }}" class="mobile-link" @if($link->active) aria-current="page" @endif @if($link->new_tab) target="_blank" @endif @if($link->external) rel="noopener noreferrer" @endif>{{ $link->label }}<x-site.icon :name="$link->external ? 'arrow-up-right' : 'chevron-right'" /></a></li>
                    @endforeach
                </ul>
            </nav>
            <div class="mobile-menu-tools">
                @include('website.partials.locale-switch', ['block' => true])
                <x-site.button :href="route('site.contact', $locale)" icon="arrow-up-right" block :current="request()->routeIs('site.contact')">{{ __('site.contact') }}</x-site.button>
            </div>
        </div>
    </div>
</header>
{{-- Runs before first paint: compact header at <= 1024px, or wider when the managed links do not fit on one line. --}}
<script>(function (h) { var check = function () { var nav = h.querySelector('[data-site-nav]'), list = nav && nav.querySelector('ul'); h.classList.remove('is-compact'); if (window.matchMedia('(max-width: 1024px)').matches || (list && list.scrollWidth > nav.clientWidth + 1)) { h.classList.add('is-compact'); } }; check(); h.gvCompact = check; })(document.currentScript.previousElementSibling);</script>
@yield('before-main')
<main id="main" tabindex="-1">@yield('content')</main>
@php($footerLinks = app(\App\Services\NavigationMenu::class)->items('footer'))
@php($socials = collect(['github' => 'GitHub', 'linkedin' => 'LinkedIn', 'instagram' => 'Instagram'])->filter(fn ($label, $key) => filled($site->get('social_'.$key))))
<footer class="site-footer on-dark">
    <div class="site-container footer-top">
        <div class="footer-brand">
            <a @class(['brand', 'brand-custom' => $site->get('logo')]) href="{{ route('site.home', $locale) }}"><img src="{{ $site->get('logo') ? asset('storage/'.$site->get('logo')) : asset('brand/logo-white.svg') }}" alt="{{ $siteName }}" width="176" height="43"></a>
            <p class="footer-tagline">{{ $site->get('tagline_'.$locale, __('site.tagline')) }}</p>
            <p class="footer-caption">{{ __('site.footer') }}</p>
        </div>
        @if($footerLinks->isNotEmpty())
        <nav class="footer-explore" aria-labelledby="footer-explore-title">
            <h2 class="footer-label" id="footer-explore-title">{{ __('site.explore_label') }}</h2>
            <ul class="footer-links">
                @foreach($footerLinks as $link)
                    @php($isFeed = $link->href === route('site.feed', $locale))
                    <li><a href="{{ $link->href }}" @if($isFeed) type="application/rss+xml" @endif @if($link->new_tab) target="_blank" @endif @if($link->external) rel="noopener noreferrer" @endif>@if($isFeed)<x-site.icon name="rss" />@endif{{ $link->label }}@if($link->external)<x-site.icon name="arrow-up-right" />@endif</a></li>
                @endforeach
            </ul>
        </nav>
        @endif
        <div class="footer-connect">
            <h2 class="footer-label">{{ __('site.connect') }}</h2>
            <ul class="footer-links">
                <li><a href="{{ route('site.contact', $locale) }}"><x-site.icon name="message" />{{ __('site.contact') }}</a></li>
                @if($site->get('contact_email'))<li><a href="mailto:{{ $site->get('contact_email') }}"><x-site.icon name="mail" />{{ $site->get('contact_email') }}</a></li>@endif
                @foreach($socials as $key => $label)
                    @php($socialHref = trim((string) $site->get('social_'.$key)))
                    @if(preg_match('#^https?://#i', $socialHref))<li><a href="{{ $socialHref }}" rel="noopener noreferrer"><x-site.icon :name="$key" />{{ $label }}</a></li>@endif
                @endforeach
            </ul>
        </div>
    </div>
    @php($legalLinks = \App\Support\LegalPages::links($locale))
    <div class="site-container footer-bottom">
        <p>© {{ date('Y') }} {{ $siteName }}. {{ __('site.rights') }}</p>
        <div class="footer-legal">
            @forelse($legalLinks as $legalLink)
                <a href="{{ $legalLink['url'] }}">{{ $legalLink['title'] }}</a>
            @empty
                <a href="{{ route('site.page', [$locale, 'privacy']) }}">{{ __('site.privacy') }}</a>
            @endforelse
        </div>
    </div>
</footer>
<button class="back-to-top" type="button" data-back-to-top aria-label="{{ __('site.back_to_top') }}" title="{{ __('site.back_to_top') }}"><x-site.icon name="arrow-up" /></button>
<div class="toast-region" data-toast-region role="status" aria-live="polite"></div>
@include('website.media-viewer')
</body>
</html>
