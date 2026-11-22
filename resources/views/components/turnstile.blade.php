@props(['surface'])
<div class="gv-turnstile" data-turnstile data-sitekey="{{ app(\App\Services\Turnstile::class)->siteKey() }}"
     data-surface="{{ $surface }}" data-language="{{ app()->getLocale() }}"
     data-loading="{{ __('turnstile.loading') }}" data-unavailable="{{ __('turnstile.unavailable') }}"
     data-expired="{{ __('turnstile.expired') }}" data-verified="{{ __('turnstile.verified') }}" wire:ignore>
    <div data-turnstile-widget></div>
    <input type="hidden" name="cf-turnstile-response" @if($surface === 'login') wire:model="turnstileToken" @endif>
    <p class="gv-turnstile-status" data-turnstile-status role="status">{{ __('turnstile.loading') }}</p>
    @if($surface === 'login')
        <x-filament::button type="button" color="gray" size="sm" data-turnstile-retry hidden>{{ __('turnstile.retry') }}</x-filament::button>
    @else
        <button type="button" class="button button-outline" data-turnstile-retry hidden>{{ __('turnstile.retry') }}</button>
    @endif
    <noscript>{{ __('turnstile.no_script') }}</noscript>
</div>
