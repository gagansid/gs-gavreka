@php
    $registry = app(\App\Services\Payments\PaymentGatewayRegistry::class);
    $driverCode = in_array($driver, \App\Models\PaymentGateway::DRIVERS, true)
        ? $driver
        : \App\Models\PaymentGateway::DRIVER_MIDTRANS;
    $endpoints = $registry->driver($driverCode)->endpoints();
    $endpointUrl = $endpoints[$mode] ?? '';
    $isProd = $mode === \App\Models\PaymentGateway::MODE_PRODUCTION;
@endphp

<div class="gv-pg-endpoint-box {{ $isProd ? 'gv-pg-endpoint-prod' : 'gv-pg-endpoint-sandbox' }}">
    @if ($isProd)
        <div class="gv-notice gv-notice-danger" role="alert" style="margin-bottom: 10px;">
            <x-filament::icon icon="heroicon-o-shield-exclamation" class="gv-notice-icon" />
            <div>
                <strong>{{ __('client.gateway_production_tab_warning_title') }}</strong>
                <p>{{ __('client.gateway_production_tab_warning_body') }}</p>
            </div>
        </div>
    @endif

    <div class="gv-pg-endpoint-row">
        <span class="gv-pg-endpoint-label">
            {{ $isProd ? __('client.gateway_endpoint_production') : __('client.gateway_endpoint_sandbox') }}
        </span>
        <code class="gv-pg-endpoint-code">{{ $endpointUrl }}</code>
    </div>
</div>
