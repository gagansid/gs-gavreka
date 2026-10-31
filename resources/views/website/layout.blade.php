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
@vite(['resources/css/app.css','resources/js/app.js'])
<style>:root{--brand:{{ preg_match('/^#[0-9a-fA-F]{6}$/',$site->get('public_primary_color','#2d4282'))?$site->get('public_primary_color','#2d4282'):'#2d4282' }};}</style>
</head>
<body>
<a class="skip-link" href="#main">{{ __('site.skip') }}</a>
<header class="site-header"><div class="container nav-wrap">
<a class="brand" href="{{ route('site.home',app()->getLocale()) }}"><img src="{{ $site->get('logo') ? asset('storage/'.$site->get('logo')) : asset('brand/logo.svg') }}" alt="Gavreka" width="166" height="40"></a>
<button class="menu-toggle" type="button" aria-expanded="false" aria-controls="navigation" data-menu-toggle>☰ <span>Menu</span></button>
<nav id="navigation" aria-label="Main"><div class="nav-links">
@foreach(['home','about','blog','projects','contact'] as $nav)
@php($href=match($nav){'home'=>route('site.home',app()->getLocale()),'about'=>route('site.page',[app()->getLocale(),'about']),'contact'=>route('site.contact',app()->getLocale()),default=>route('site.index',[app()->getLocale(),$nav])})
<a href="{{ $href }}" @class(['nav-link','active'=>url()->current()===$href])>{{ __('site.'.$nav) }}</a>
@endforeach
</div><div class="locale-switch">
@foreach(['id','en'] as $language)
@if(isset($translations) && ! isset($translations[$language]))<span title="{{ __('site.unavailable') }}" class="muted">{{ strtoupper($language) }}</span>
@else<a lang="{{ $language }}" @class(['selected'=>$language===app()->getLocale()]) href="{{ isset($translations)?route('site.show',[$language,$kind,$translations[$language]->slug]):url(preg_replace('#^/(id|en)(/|$)#','/'.$language.'$2',request()->getPathInfo())) }}">{{ strtoupper($language) }}</a>@endif
@endforeach
</div></nav></div></header>
<main id="main">@yield('content')</main>
<footer class="site-footer"><div class="container footer-grid"><div><a href="{{ route('site.home',app()->getLocale()) }}"><img src="{{ asset('brand/logo-white.svg') }}" alt="Gavreka" width="166" height="40"></a><p>{{ __('site.footer') }}</p></div><div class="footer-links"><a href="{{ route('site.page',[app()->getLocale(),'privacy']) }}">{{ __('site.privacy') }}</a><a href="{{ route('site.contact',app()->getLocale()) }}">{{ __('site.contact') }}</a>@foreach(['github','instagram','linkedin'] as $social)@if($site->get('social_'.$social))<a href="{{ $site->get('social_'.$social) }}" rel="noopener noreferrer">{{ ucfirst($social) }}</a>@endif @endforeach</div></div><div class="container footer-bottom">© {{ date('Y') }} Gavreka. {{ __('site.rights') }}</div></footer>
</body></html>
