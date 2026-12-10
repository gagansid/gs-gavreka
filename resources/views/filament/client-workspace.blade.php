@php($cmsEnabled = \App\Support\PlatformFeatures::cmsWebsite())
<a class="gv-workspace" href="{{ $cmsEnabled ? route('site.home', ['locale' => app()->getLocale()]) : url('/client') }}" @if($cmsEnabled) target="_blank" rel="noopener" @endif aria-label="{{ __('ui.open_site') }}">
    <x-filament::icon icon="heroicon-o-briefcase" class="gv-workspace-icon" />
    <span class="gv-workspace-text"><small>{{ __('client.portal_name') }}</small><strong>{{ \App\Support\Brand::name() }}</strong></span>
    @if($cmsEnabled)<x-filament::icon icon="heroicon-o-arrow-top-right-on-square" class="gv-workspace-external" />@endif
</a>
