<div class="gv-mfa-status">
    <div class="gv-mfa-status-head">
        @if ($enabled)
            <x-ui.badge :label="__('ui.security_mfa_active')" tone="success" icon="heroicon-o-check-circle" />
        @elseif ($required)
            <x-ui.badge :label="__('ui.security_mfa_required')" tone="warning" icon="heroicon-o-exclamation-triangle" />
        @else
            <x-ui.badge :label="__('ui.security_mfa_inactive')" tone="gray" icon="heroicon-o-shield-exclamation" />
        @endif
        @if ($enabled)
            <span class="gv-mfa-recovery-pill">{{ __('ui.security_recovery_remaining', ['count' => $recoveryCount]) }}</span>
        @endif
    </div>
    <p class="gv-mfa-status-copy">{{ $enabled ? ($activeHelp ?? __('ui.security_mfa_active_help')) : ($inactiveHelp ?? __('ui.security_mfa_inactive_help')) }}</p>
</div>
