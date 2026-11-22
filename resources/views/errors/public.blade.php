<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $status }} — {{ __('errors.'.$key.'.0') }} — Gavreka</title>
    <link rel="icon" href="/brand/favicon.svg" type="image/svg+xml">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Montserrat:wght@600;700;800&display=swap" rel="stylesheet">
    <style>@include('errors.styles')</style>
</head>
<body>
    <header><a href="/{{ $locale }}" aria-label="Gavreka"><img src="/brand/logo.svg" alt="Gavreka" width="200" height="48"></a></header>
    <main>
        <div class="error-art" aria-hidden="true"><span class="orbit"></span><img src="/brand/mark.svg" alt="" width="72" height="72"><span class="error-code">{{ $status }}</span></div>
        <div class="error-copy">
            <p class="eyebrow">GAVREKA <span>/</span> {{ __('errors.label') }}</p>
            <h1>{{ __('errors.'.$key.'.0') }}</h1>
            <p class="description">{{ ($message ?? null) ?: __('errors.'.$key.'.1') }}</p>
            <div class="actions"><a class="button" href="/{{ $locale }}">{{ __('errors.home') }} <span aria-hidden="true">↗</span></a>
            @if($status === 419)<a class="text-link" href="/{{ $locale }}/contact">{{ __('errors.contact') }}</a>
            @else<a class="text-link" href="/{{ $locale }}/projects">{{ __('errors.projects') }}</a>@endif</div>
        </div>
    </main>
    <footer><span>{{ __('errors.footer') }}</span><span>Gavreka · {{ $status }}</span></footer>
</body>
</html>
