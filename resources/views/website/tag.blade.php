@extends('website.layout')
@section('title',$tag->label.' — Gavreka')
@section('content')<section class="container section"><p class="eyebrow">{{ __('site.tag') }}</p><h1 class="page-title">#{{ $tag->label }}</h1><h2 class="section-subheading">{{ __('site.blog') }}</h2>@include('website.cards',['items'=>$posts,'kind'=>'blog'])<h2 class="section-subheading">{{ __('site.projects') }}</h2>@include('website.cards',['items'=>$projects,'kind'=>'projects'])</section>@endsection
