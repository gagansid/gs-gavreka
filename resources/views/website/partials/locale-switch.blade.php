{{-- Language switch: same URLs as before (translation slug, alternate links, or the switched path). --}}
<div @class(['segmented', 'locale-switch', 'segmented-block' => $block ?? false]) role="group" aria-label="{{ __('site.language') }}">
    @foreach(\App\Support\Locales::codes() as $language)
        @if((isset($translations) && ! isset($translations[$language])) || (isset($alternateLinks) && ! isset($alternateLinks[$language]) && ! ($preview ?? false)))
            <span class="segment is-disabled" tabindex="0" aria-disabled="true" title="{{ __('site.unavailable') }}" aria-label="{{ strtoupper($language).' — '.__('site.unavailable') }}"><x-site.flag :locale="$language" /><span>{{ strtoupper($language) }}</span></span>
        @else
            <a lang="{{ $language }}" hreflang="{{ $language }}" @class(['segment', 'is-selected' => $language === app()->getLocale()]) @if($language === app()->getLocale()) aria-current="true" @endif href="{{ isset($translations) ? route('site.show', [$language, $kind, $translations[$language]->slug]) : ($alternateLinks[$language] ?? url(\App\Support\Locales::switchPath(request()->getPathInfo(), $language))) }}"><x-site.flag :locale="$language" /><span>{{ strtoupper($language) }}</span></a>
        @endif
    @endforeach
</div>
