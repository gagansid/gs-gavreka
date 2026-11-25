<div class="gv-auth-recovery-link">
    <span>{{ __('security.login_recovery_prompt') }}</span>
    <x-filament::link :href="route('filament.admin.auth.account-recovery')">{{ __('security.login_recovery_action') }}</x-filament::link>
</div>
