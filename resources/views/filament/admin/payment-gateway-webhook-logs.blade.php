<div class="gv-stack">
    <p class="gv-page-note">{{ __('client.webhook_logs_desc') }}</p>
    <div class="gv-table-scroll">
        <table class="gv-mini-table">
            <thead>
                <tr>
                    <th>{{ __('admin.time') }}</th>
                    <th>{{ __('client.gateway_active_mode') }}</th>
                    <th>{{ __('client.order_id') }}</th>
                    <th>{{ __('client.webhook_signature') }}</th>
                    <th>{{ __('admin.status') }}</th>
                    <th class="gv-num">HTTP</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($logs as $log)
                    @php
                        $statusTone = match ($log->processing_status) {
                            \App\Models\ClientPaymentWebhookLog::STATUS_PROCESSED => 'success',
                            \App\Models\ClientPaymentWebhookLog::STATUS_IGNORED_DUPLICATE => 'info',
                            \App\Models\ClientPaymentWebhookLog::STATUS_REJECTED_SIGNATURE => 'danger',
                            \App\Models\ClientPaymentWebhookLog::STATUS_REJECTED_MISMATCH => 'warning',
                            default => 'danger',
                        };
                    @endphp
                    <tr>
                        <td>{{ $log->received_at?->timezone($zone)->translatedFormat($dateTimeFormat.':s') ?? '—' }}</td>
                        <td>
                            @if ($log->mode === \App\Models\PaymentGateway::MODE_PRODUCTION)
                                <x-ui.badge :label="__('client.mode_production_short')" tone="success" />
                            @elseif ($log->mode === \App\Models\PaymentGateway::MODE_SANDBOX)
                                <x-ui.badge label="[SANDBOX]" tone="warning" />
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            <span class="gv-code-pill">{{ $log->external_order_id ?: '—' }}</span>
                            @if (filled($log->error_message))
                                <small>{{ $log->error_message }}</small>
                            @endif
                        </td>
                        <td>
                            <x-ui.badge
                                :label="$log->signature_valid ? __('client.signature_valid') : __('client.signature_invalid')"
                                :tone="$log->signature_valid ? 'success' : 'danger'"
                            />
                        </td>
                        <td>
                            <x-ui.badge :label="$log->processing_status" :tone="$statusTone" />
                        </td>
                        <td class="gv-num">{{ $log->http_status }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="gv-empty">{{ __('client.no_webhook_logs_yet') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
