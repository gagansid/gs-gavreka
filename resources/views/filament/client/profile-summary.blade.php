<section class="gv-card gv-security-summary">
    <header class="gv-card-header">
        <x-filament::icon icon="heroicon-o-identification" class="gv-card-icon" />
        <div>
            <h2>{{ __('ui.security_summary') }}</h2>
            <p>{{ __('client.profile_summary_desc') }}</p>
        </div>
    </header>
    <div class="gv-card-body">
        <div class="gv-security-identity">
            <x-filament-panels::avatar.user :user="$user" class="gv-security-avatar" />
            <div class="gv-security-identity-text">
                <strong>{{ $user->name }}</strong>
                <span>{{ $user->email }}</span>
                @if (filled($companyName))
                    <span>{{ $companyName }}@if (filled($jobTitle)) · {{ $jobTitle }}@endif</span>
                @endif
            </div>
        </div>
        <dl class="gv-security-facts">
            <div>
                <dt>{{ __('client.account_type') }}</dt>
                <dd><x-ui.badge :label="__('client.account_type_buyer')" tone="primary" /></dd>
            </div>
            <div>
                <dt>{{ __('ui.security_mfa') }}</dt>
                <dd>
                    <x-ui.badge
                        :label="$mfaEnabled ? __('ui.security_mfa_active') : __('ui.security_policy_optional')"
                        :tone="$mfaEnabled ? 'success' : 'gray'"
                        :icon="$mfaEnabled ? 'heroicon-o-check-circle' : 'heroicon-o-shield-exclamation'"
                    />
                </dd>
            </div>
            <div>
                <dt>{{ __('admin.language') }}</dt>
                <dd>{{ $localeLabel }}</dd>
            </div>
        </dl>
    </div>
</section>
