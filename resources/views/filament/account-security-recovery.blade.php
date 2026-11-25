<div class="gv-mfa-status">
    <div class="gv-mfa-status-head">
        @if ($count > 2)
            <x-ui.badge :label="__('ui.security_recovery_remaining', ['count' => $count])" tone="success" icon="heroicon-o-key" />
        @elseif ($count > 0)
            <x-ui.badge :label="__('ui.security_recovery_remaining', ['count' => $count])" tone="warning" icon="heroicon-o-exclamation-triangle" />
        @else
            <x-ui.badge :label="__('ui.security_recovery_none')" tone="gray" icon="heroicon-o-key" />
        @endif
        @if (filled($generatedAt))
            <span class="gv-mfa-recovery-pill">{{ __('security.recovery_generated_at', ['date' => $generatedAt]) }}</span>
        @endif
    </div>
    <p class="gv-mfa-status-copy">{{ $count > 0 ? __('security.recovery_active_help') : __('security.recovery_inactive_help') }}</p>
</div>
