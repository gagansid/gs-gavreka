<x-filament-panels::layout.base :livewire="$livewire">
    <main class="cashier-auth fi-auth-shell">
        <div class="cashier-auth-inner">
            <section class="cashier-auth-brand">
                <img src="{{ asset('brand/logo-white.svg') }}" alt="Gavreka" class="gavreka-auth-logo">
                <h2>{{ __('ui.login_heading') }}</h2>
                <p>{{ __('ui.login_description') }}</p>
                <ul>
                    @foreach (['heroicon-o-document-text' => 'login_content', 'heroicon-o-cube' => 'login_projects', 'heroicon-o-shield-check' => 'login_security'] as $icon => $label)
                        <li>{{ \Filament\Support\generate_icon_html($icon, attributes: new \Illuminate\View\ComponentAttributeBag(['class'=>'site-icon'])) }} {{ __('ui.'.$label) }}</li>
                    @endforeach
                </ul>
            </section>
            <div class="cashier-auth-column">
                <div class="cashier-auth-card">{{ $slot }}</div>
                <p class="cashier-auth-version">Gavreka · {{ __('ui.workspace') }} · v1.0.0</p>
            </div>
        </div>
    </main>
</x-filament-panels::layout.base>
