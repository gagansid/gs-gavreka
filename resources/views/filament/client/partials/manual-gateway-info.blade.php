@if ($emptyGateways)
    <div class="gv-notice gv-notice-warning" role="status">
        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="gv-notice-icon" />
        <div>
            <strong>{{ __('client.no_active_gateways_title') }}</strong>
            <p>{{ __('client.no_active_gateways_body') }}</p>
        </div>
    </div>
@elseif ($gateway)
    @if ($gateway->isManual())
        @php $bank = $gateway->manualTransferDetails(); @endphp
        <div class="gv-manual-bank-box">
            <div class="gv-manual-bank-head">
                <x-filament::icon icon="heroicon-o-building-library" class="gv-notice-icon" />
                <strong>{{ __('client.manual_bank_destination_title') }}</strong>
            </div>
            <dl class="gv-security-facts" style="margin-top: 8px;">
                <div>
                    <dt>{{ __('client.manual_bank_name') }}</dt>
                    <dd>{{ $bank['bank_name'] ?: '—' }}</dd>
                </div>
                <div>
                    <dt>{{ __('client.manual_account_number') }}</dt>
                    <dd><span class="gv-code-pill">{{ $bank['account_number'] ?: '—' }}</span></dd>
                </div>
                <div>
                    <dt>{{ __('client.manual_account_holder') }}</dt>
                    <dd>{{ $bank['account_holder'] ?: '—' }}</dd>
                </div>
            </dl>
            @if (filled($bank['instructions']))
                <p class="gv-page-note" style="margin-top: 8px; white-space: pre-line;">{{ $bank['instructions'] }}</p>
            @endif
        </div>
    @else
        <div class="gv-notice {{ $gateway->isSandbox() ? 'gv-notice-warning' : 'gv-notice-info' }}" role="status">
            <x-filament::icon :icon="$gateway->isSandbox() ? 'heroicon-o-beaker' : 'heroicon-o-shield-check'" class="gv-notice-icon" />
            <div>
                <strong>
                    {{ $gateway->isSandbox() ? __('client.online_checkout_sandbox_title') : __('client.online_checkout_live_title') }}
                </strong>
                <p>
                    {{ $gateway->isSandbox() ? __('client.online_checkout_sandbox_desc') : __('client.online_checkout_live_desc') }}
                </p>
            </div>
        </div>
    @endif
@endif
