<section class="gv-card gv-security-summary">
    <header class="gv-card-header">
        <x-filament::icon icon="heroicon-o-identification" class="gv-card-icon" />
        <div>
            <h2>{{ __('ui.security_summary') }}</h2>
            <p>{{ __('ui.security_summary_desc') }}</p>
        </div>
    </header>
    <div class="gv-card-body">
        <div class="gv-security-identity">
            <x-filament-panels::avatar.user :user="$user" class="gv-security-avatar" />
            <div class="gv-security-identity-text">
                <strong>{{ $user->name }}</strong>
                <span>{{ $user->email }}</span>
                @if (filled($user->phone))
                    <span>{{ $user->phone }}</span>
                @endif
            </div>
        </div>
        <dl class="gv-security-facts">
            <div>
                <dt>{{ __('admin.roles') }}</dt>
                <dd>
                    @forelse ($roles as $role)
                        <x-ui.badge :label="$role" tone="primary" />
                    @empty
                        <span>—</span>
                    @endforelse
                </dd>
            </div>
            <div>
                <dt>{{ __('admin.email_address') }}</dt>
                <dd>
                    <x-ui.badge
                        :label="$emailVerified ? __('security.verified') : __('security.unverified')"
                        :tone="$emailVerified ? 'success' : ($emailRequired ? 'warning' : 'gray')"
                        :icon="$emailVerified ? 'heroicon-o-check-circle' : 'heroicon-o-clock'"
                    />
                </dd>
            </div>
            <div>
                <dt>{{ __('security.whatsapp_label') }}</dt>
                <dd>
                    <x-ui.badge
                        :label="$phoneVerified ? __('security.verified') : (filled($user->phone) ? __('security.unverified') : __('security.not_set'))"
                        :tone="$phoneVerified ? 'success' : ($phoneRequired ? 'warning' : 'gray')"
                        :icon="$phoneVerified ? 'heroicon-o-check-circle' : 'heroicon-o-device-phone-mobile'"
                    />
                </dd>
            </div>
            <div>
                <dt>{{ __('security.recovery_section') }}</dt>
                <dd>
                    <x-ui.badge
                        :label="$accountRecoveryCount > 0 ? __('ui.security_recovery_remaining', ['count' => $accountRecoveryCount]) : __('ui.security_recovery_none')"
                        :tone="$accountRecoveryCount > 2 ? 'success' : ($accountRecoveryCount > 0 ? 'warning' : 'gray')"
                    />
                </dd>
            </div>
            <div>
                <dt>{{ __('ui.security_policy') }}</dt>
                <dd>
                    <x-ui.badge
                        :label="$mfaRequired ? __('ui.security_policy_required') : __('ui.security_policy_optional')"
                        :tone="$mfaRequired ? 'warning' : 'gray'"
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
