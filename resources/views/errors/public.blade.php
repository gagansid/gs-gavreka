@php($brandName = \App\Support\Brand::fallbackName())
<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $status }} — {{ __('errors.'.$key.'.0') }} — {{ $brandName }}</title>
    <link rel="icon" href="/brand/favicon.svg" type="image/svg+xml">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Montserrat:wght@600;700&display=swap" rel="stylesheet">
    <style>@include('errors.styles')</style>
</head>
<body>
    @php($arrow = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h16m-6-6 6 6-6 6"/></svg>')
    <header><div class="wrap">
        <a href="/{{ $locale }}" aria-label="{{ $brandName }}">
            @if(\App\Support\Brand::isDefaultIdentity($brandName))
                <img src="/brand/logo.svg" alt="{{ $brandName }}" width="200" height="48">
            @else
                <strong style="font-size:1.35rem;font-weight:700;letter-spacing:-0.02em;color:inherit">{{ $brandName }}.</strong>
            @endif
        </a>
        <a class="back" href="/{{ $locale }}"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12H4m6-6-6 6 6 6"/></svg><span>{{ __('errors.home') }}</span></a>
    </div></header>
    <main><div class="wrap">
        <div class="art" aria-hidden="true">
            @if(\App\Support\Brand::isDefaultIdentity($brandName))
                <img src="/brand/mark-white.svg" alt="" width="56" height="56">
            @endif
            <span class="code">{{ $status }}</span>
        </div>
        <div>
            <p class="eyebrow">{{ $brandName }} / {{ __('errors.label') }}</p>
            <h1>{{ __('errors.'.$key.'.0') }}</h1>
            <p class="description">{{ ($message ?? null) ?: __('errors.'.$key.'.1') }}</p>
            <div class="actions">
                <a class="btn btn-primary" href="/{{ $locale }}">{{ __('errors.home') }}{!! $arrow !!}</a>
                @if($status === 419)
                    <a class="btn btn-secondary" href="/{{ $locale }}/contact">{{ __('errors.contact') }}{!! $arrow !!}</a>
                @else
                    <a class="btn btn-secondary" href="/{{ $locale }}/projects">{{ __('errors.projects') }}{!! $arrow !!}</a>
                @endif
            </div>
        </div>
    </div></main>
    <footer><div class="wrap"><span>{{ __('errors.footer') }}</span><span>{{ $brandName }} · {{ $status }}</span></div></footer>
</body>
</html>
