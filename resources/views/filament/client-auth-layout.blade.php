@php
    $brandName = \App\Support\Brand::name();
    $brandLogo = \App\Support\Brand::logoPath();
@endphp
<x-filament-panels::layout.base :livewire="$livewire">
    <main class="cashier-auth fi-auth-shell">
        <div class="cashier-auth-inner">
            <section class="cashier-auth-brand">
                @if($brandLogo)
                    <img src="{{ asset('storage/'.$brandLogo) }}" alt="{{ $brandName }}" class="gavreka-auth-logo">
                @elseif(\App\Support\Brand::isDefaultIdentity($brandName))
                    <img src="{{ asset('brand/logo-white.svg') }}" alt="{{ $brandName }}" class="gavreka-auth-logo">
                @endif
                <h2>{{ __('client.portal_login_heading') }}</h2>
                <p>{{ __('client.portal_login_description') }}</p>
                <ul>
                    @foreach (['heroicon-o-clipboard-document-check' => 'portal_login_progress', 'heroicon-o-credit-card' => 'portal_login_billing', 'heroicon-o-shield-check' => 'portal_login_security'] as $icon => $label)
                        <li>{{ \Filament\Support\generate_icon_html($icon, attributes: new \Illuminate\View\ComponentAttributeBag(['class' => 'site-icon'])) }} {{ __('client.'.$label) }}</li>
                    @endforeach
                </ul>
            </section>
            <div class="cashier-auth-column">
                <div class="cashier-auth-card">{{ $slot }}</div>
                <p class="cashier-auth-version">{{ $brandName }} · {{ __('client.portal_name') }} · {{ \App\Support\Brand::version() }}</p>
            </div>
        </div>
    </main>
</x-filament-panels::layout.base>
