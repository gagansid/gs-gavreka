@php($cmsEnabled = \App\Support\PlatformFeatures::cmsWebsite())
<a class="gv-workspace" href="{{ $cmsEnabled ? route('site.home', ['locale' => app()->getLocale()]) : url('/admin') }}" @if($cmsEnabled) target="_blank" rel="noopener" @endif aria-label="{{ __('ui.open_site') }}">
    <x-filament::icon icon="heroicon-o-squares-2x2" class="gv-workspace-icon" />
    <span class="gv-workspace-text"><small>{{ __('ui.workspace') }}</small><strong>{{ \App\Support\Brand::name() }}</strong></span>
    @if($cmsEnabled)<x-filament::icon icon="heroicon-o-arrow-top-right-on-square" class="gv-workspace-external" />@endif
</a>
