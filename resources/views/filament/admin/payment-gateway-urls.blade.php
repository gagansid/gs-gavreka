<div class="gv-pg-urls-grid">
    <div
        class="gv-pg-copy-row"
        x-data="{
            copied: false,
            url: {{ \Illuminate\Support\Js::from($webhookUrl) }},
            copy() {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(this.url);
                }
                this.copied = true;
                setTimeout(() => this.copied = false, 2000);
            }
        }"
    >
        <div class="gv-pg-copy-meta">
            <strong>{{ __('client.webhook_callback_url') }}</strong>
            <p>{{ $isManual ? __('client.webhook_manual_not_needed') : __('client.webhook_callback_url_help') }}</p>
        </div>
        <div class="gv-pg-copy-bar">
            <input type="text" readonly value="{{ $webhookUrl }}" class="gv-native-input gv-mono-input" aria-label="{{ __('client.webhook_callback_url') }}" />
            <x-filament::button
                type="button"
                size="sm"
                color="primary"
                outlined
                icon="heroicon-o-clipboard-document"
                x-on:click="copy()"
            >
                <span x-show="!copied">{{ __('client.copy_url') }}</span>
                <span x-show="copied" x-cloak>{{ __('client.copied_label') }}</span>
            </x-filament::button>
        </div>
    </div>

    <div
        class="gv-pg-copy-row"
        x-data="{
            copied: false,
            url: {{ \Illuminate\Support\Js::from($returnUrl) }},
            copy() {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(this.url);
                }
                this.copied = true;
                setTimeout(() => this.copied = false, 2000);
            }
        }"
    >
        <div class="gv-pg-copy-meta">
            <strong>{{ __('client.return_redirect_url') }}</strong>
            <p>{{ __('client.return_redirect_url_help') }}</p>
        </div>
        <div class="gv-pg-copy-bar">
            <input type="text" readonly value="{{ $returnUrl }}" class="gv-native-input gv-mono-input" aria-label="{{ __('client.return_redirect_url') }}" />
            <x-filament::button
                type="button"
                size="sm"
                color="gray"
                outlined
                icon="heroicon-o-clipboard-document"
                x-on:click="copy()"
            >
                <span x-show="!copied">{{ __('client.copy_url') }}</span>
                <span x-show="copied" x-cloak>{{ __('client.copied_label') }}</span>
            </x-filament::button>
        </div>
    </div>
</div>
