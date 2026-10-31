@extends('website.layout')
@section('title',$page->title.' — Gavreka')
@section('content')<section class="container article"><p class="eyebrow">GAVREKA</p><h1>{{ $page->title }}</h1><div class="prose">@if($page->body){!! \App\Services\ContentRenderer::render($page->body) !!}@else<p>{{ __('site.page_empty') }}</p>@endif</div></section>@endsection
