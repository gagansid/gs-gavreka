<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', $site->get('site_name','Gavreka'))</title>
<meta name="description" content="@yield('description', $site->get('seo_description_'.app()->getLocale(), __('site.tagline')))">
<meta property="og:title" content="@yield('title', 'Gavreka')"><meta property="og:description" content="@yield('description', __('site.tagline'))"><meta property="og:type" content="website"><meta property="og:url" content="{{ url()->current() }}">
<meta property="og:image" content="{{ $site->get('share_image')?asset('storage/'.$site->get('share_image')):asset('brand/social-card.png') }}">
<link rel="apple-touch-icon" href="{{ asset('brand/icon-180.png') }}"><link rel="canonical" href="{{ url()->current() }}"><link rel="icon" href="{{ $site->get('favicon') ? asset('storage/'.$site->get('favicon')) : asset('brand/favicon.svg') }}" type="image/svg+xml">
@foreach(['id','en'] as $language)
@if(isset($translations))
@if(isset($translations[$language]))<link rel="alternate" hreflang="{{ $language }}" href="{{ route('site.show',[$language,$kind,$translations[$language]->slug]) }}">@endif
@else<link rel="alternate" hreflang="{{ $language }}" href="{{ url(preg_replace('#^/(id|en)(/|$)#','/'.$language.'$2',request()->getPathInfo())) }}">@endif
@endforeach
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Montserrat:wght@600;700;800&display=swap" rel="stylesheet">
@vite(['resources/css/app.css','resources/js/app.js'])
<style>:root{--brand:{{ preg_match('/^#[0-9a-fA-F]{6}$/',$site->get('public_primary_color','#2d4282'))?$site->get('public_primary_color','#2d4282'):'#2d4282' }};}</style>
</head>
<body class="public-site">
<a class="skip-link" href="#main">{{ __('site.skip') }}</a>
<header class="site-header">
    <div class="container nav-wrap">
        <a class="brand" href="{{ route('site.home', app()->getLocale()) }}"><img src="{{ $site->get('logo') ? asset('storage/'.$site->get('logo')) : asset('brand/logo.svg') }}" alt="{{ $site->get('site_name', 'Gavreka') }}" width="166" height="40"></a>
        <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="navigation" data-menu-toggle>
            <x-site.icon name="menu" class="menu-open-icon" /><x-site.icon name="close" class="menu-close-icon" /><span>{{ __('site.menu') }}</span>
        </button>
        <nav id="navigation" aria-label="{{ __('site.navigation') }}">
            <div class="nav-links">
                @foreach(['home', 'about', 'projects', 'blog'] as $nav)
                    @php
                        $href = match($nav) {
                            'home' => route('site.home', app()->getLocale()),
                            'about' => route('site.page', [app()->getLocale(), 'about']),
                            default => route('site.index', [app()->getLocale(), $nav]),
                        };
                        $active = url()->current() === $href || ($nav !== 'home' && str_starts_with(url()->current(), $href.'/'));
                    @endphp
                    <a href="{{ $href }}" @class(['nav-link', 'active' => $active]) @if($active) aria-current="page" @endif>{{ __('site.'.$nav) }}</a>
                @endforeach
            </div>
            <div class="nav-tools">
                <div class="locale-switch" role="group" aria-label="{{ __('site.language') }}">

                    @foreach(['id', 'en'] as $language)
                        @if(isset($translations) && !isset($translations[$language]))
                            <span tabindex="0" aria-disabled="true" title="{{ __('site.unavailable') }}" aria-label="{{ strtoupper($language).' — '.__('site.unavailable') }}" class="locale-option muted"><x-site.flag :locale="$language" /><span>{{ strtoupper($language) }}</span></span>
                        @else
                            <a lang="{{ $language }}" hreflang="{{ $language }}" @class(['locale-option', 'selected' => $language === app()->getLocale()]) @if($language === app()->getLocale()) aria-current="true" @endif href="{{ isset($translations) ? route('site.show', [$language, $kind, $translations[$language]->slug]) : url(preg_replace('#^/(id|en)(/|$)#', '/'.$language.'$2', request()->getPathInfo())) }}"><x-site.flag :locale="$language" /><span>{{ strtoupper($language) }}</span></a>
                        @endif
                    @endforeach
                </div>
                <a class="button button-small" href="{{ route('site.contact', app()->getLocale()) }}">{{ __('site.contact') }}<x-site.icon name="arrow-up-right" /></a>
            </div>
        </nav>
    </div>
</header>
<main id="main" tabindex="-1">@yield('content')</main>
<footer class="site-footer">
    <div class="container footer-grid">
        <div class="footer-brand">
            <a @class(['brand', 'brand-custom' => $site->get('logo')]) href="{{ route('site.home', app()->getLocale()) }}"><img src="{{ $site->get('logo') ? asset('storage/'.$site->get('logo')) : asset('brand/logo-white.svg') }}" alt="{{ $site->get('site_name', 'Gavreka') }}" width="166" height="40"></a>
            <p>{{ $site->get('tagline_'.app()->getLocale(), __('site.tagline')) }}</p>
            <span class="footer-caption">{{ __('site.footer') }}</span>
        </div>
        <div class="footer-column">
            <p class="footer-label">{{ __('site.explore_label') }}</p>
            <a href="{{ route('site.page', [app()->getLocale(), 'about']) }}">{{ __('site.about') }}</a>
            <a href="{{ route('site.index', [app()->getLocale(), 'projects']) }}">{{ __('site.projects') }}</a>
            <a href="{{ route('site.index', [app()->getLocale(), 'blog']) }}">{{ __('site.blog') }}</a>
        </div>
        <div class="footer-column">
            <p class="footer-label">{{ __('site.connect') }}</p>
            <a href="{{ route('site.contact', app()->getLocale()) }}">{{ __('site.contact') }}<x-site.icon /></a>
            @foreach(['github', 'instagram', 'linkedin'] as $social)
                @if($site->get('social_'.$social))<a href="{{ $site->get('social_'.$social) }}" rel="noopener noreferrer">{{ ucfirst($social) }}<x-site.icon /></a>@endif
            @endforeach
        </div>
    </div>
    <div class="container footer-bottom"><span>© {{ date('Y') }} {{ $site->get('site_name', 'Gavreka') }}. {{ __('site.rights') }}</span><a href="{{ route('site.page', [app()->getLocale(), 'privacy']) }}">{{ __('site.privacy') }}</a></div>
</footer>
@include('website.lightbox')
</body>
</html>
