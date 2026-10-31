<button type="button" class="gv-theme-toggle" x-data x-on:click="$store.theme = $store.theme === 'dark' ? 'light' : 'dark'" aria-label="{{ __('ui.toggle_theme') }}" title="{{ __('ui.toggle_theme') }}">
    <x-filament::icon icon="heroicon-o-sun" class="gv-light-icon" /><x-filament::icon icon="heroicon-o-moon" class="gv-dark-icon" />
</button>
<span class="gv-user-name">{{ auth()->user()?->name }}</span>
