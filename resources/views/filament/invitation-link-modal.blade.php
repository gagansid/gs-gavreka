<div
    class="gv-recovery-modal"
    x-data="{
        copied: false,
        url: @js($url),
        copyLink() {
            const finish = () => {
                this.copied = true;
                setTimeout(() => this.copied = false, 2200);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(this.url).then(finish).catch(() => this.fallbackCopy(finish));
            } else {
                this.fallbackCopy(finish);
            }
        },
        fallbackCopy(done) {
            const el = this.$refs.linkInput;
            if (!el) return;
            el.focus();
            el.select();
            try { document.execCommand('copy'); done(); } catch (e) {}
        }
    }"
>
    <div class="gv-recovery-warning">
        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="gv-recovery-warning-icon" />
        <div>
            <strong>
                {{ $deliveryStatus === 'failed' ? __('client.invitation_delivery_failed_title') : __('client.invitation_smtp_unavailable_title') }}
            </strong>
            <p style="margin-top: 2px;">
                {{ __('client.secure_link_onetime_warning') }}
            </p>
        </div>
    </div>

    <div class="gv-channel-box">
        <div class="gv-channel-body">
            <span class="gv-channel-title">{{ __('admin.email_address') }}</span>
            <span class="gv-channel-value">{{ $email }}</span>
            @if (filled($expiresAt))
                <span class="gv-channel-help">{{ __('client.expires_at') }}: {{ $expiresAt }}</span>
            @endif
        </div>
        <div class="fi-input-wrp" style="padding: 6px 10px;">
            <input
                x-ref="linkInput"
                type="text"
                readonly
                value="{{ $url }}"
                class="fi-input"
                style="font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px;"
                x-on:focus="$el.select()"
            >
        </div>
        <div class="gv-recovery-actions">
            <x-filament::button
                type="button"
                color="primary"
                size="sm"
                icon="heroicon-o-clipboard-document"
                x-on:click="copyLink()"
            >
                <span x-show="!copied">{{ __('client.copy_secure_invite_link') }}</span>
                <span x-show="copied" x-cloak>{{ __('security.recovery_copied') }}</span>
            </x-filament::button>
        </div>
    </div>
</div>
