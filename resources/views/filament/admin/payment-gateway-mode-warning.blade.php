@if ($mode === \App\Models\PaymentGateway::MODE_PRODUCTION)
    <div class="gv-notice gv-notice-danger" role="alert">
        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="gv-notice-icon" />
        <div>
            <strong>{{ __('client.gateway_production_warning_title') }}</strong>
            <p>{{ __('client.gateway_production_warning_body') }}</p>
        </div>
    </div>
@else
    <div class="gv-notice gv-notice-warning" role="status">
        <x-filament::icon icon="heroicon-o-beaker" class="gv-notice-icon" />
        <div>
            <strong>{{ __('client.gateway_sandbox_notice_title') }}</strong>
            <p>{{ __('client.gateway_sandbox_notice_body') }}</p>
        </div>
    </div>
@endif
