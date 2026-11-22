@extends('website.layout')
@section('title', \App\Support\Seo::title($item->seo_title ?: $item->title))
@section('description', (string) ($item->seo_description ?: $item->excerpt))
@php $seo = ($preview ?? false) ? [] : \App\Support\Seo::content($item, $kind); @endphp
@section('content')
@php
    $locale = app()->getLocale();
    $doc = \App\Services\ContentRenderer::document($item->body);
    $profiles = \App\Services\PublicProfiles::available(collect([$item->content->author_id])->merge($kind === 'projects' ? $item->content->members->pluck('id') : []), $locale);
    $date = $item->publicDate();
    $dateLabel = $date?->timezone($site->get('timezone', 'Asia/Jakarta'))->translatedFormat($site->get('date_format', 'd M Y'));
    $crumbs = [[$site->get('site_name', 'Gavreka'), route('site.home', $locale)], [__('site.'.$kind), route('site.index', [$locale, $kind])], [$item->title, null]];
@endphp
@if($preview ?? false)<x-site.preview-banner />@endif
@include($kind === 'projects' ? 'website.partials.project' : 'website.partials.article')
@endsection
