<a class="gv-workspace" href="{{ route('site.home', ['locale' => app()->getLocale()]) }}" target="_blank" rel="noopener" aria-label="{{ __('ui.open_site') }}">
    <x-filament::icon icon="heroicon-o-squares-2x2" class="gv-workspace-icon" />
    <span class="gv-workspace-text"><small>{{ __('ui.workspace') }}</small><strong>Gavreka</strong></span>
    <x-filament::icon icon="heroicon-o-arrow-top-right-on-square" class="gv-workspace-external" />
</a>