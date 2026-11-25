@php
    $plainText = implode(PHP_EOL, $codes);
    $downloadHref = 'data:text/plain;charset=utf-8,'.rawurlencode($headerNote.PHP_EOL.PHP_EOL.$plainText.PHP_EOL);
@endphp

<div
    class="gv-recovery-modal"
    x-data="{
        copied: false,
        copyAll() {
            const text = {{ \Illuminate\Support\Js::from($plainText) }};
            if (window.navigator.clipboard && window.navigator.clipboard.writeText) {
                window.navigator.clipboard.writeText(text).then(() => {
                    this.copied = true;
                    setTimeout(() => { this.copied = false; }, 2500);
                });
            }
        }
    }"
>
    <div class="gv-recovery-warning">
        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="gv-recovery-warning-icon" />
        <p>{{ __('security.recovery_modal_warning') }}</p>
    </div>

    <ul class="gv-recovery-grid" aria-label="{{ __('security.recovery_section') }}">
        @foreach ($codes as $code)
            <li><code>{{ $code }}</code></li>
        @endforeach
    </ul>

    <div class="gv-recovery-actions">
        <button type="button" class="fi-btn fi-color-gray fi-outlined fi-size-sm gv-recovery-btn" x-on:click="copyAll()">
            <span x-show="!copied" class="gv-recovery-btn-inner">
                <x-filament::icon icon="heroicon-o-clipboard-document" class="gv-icon-sm" />
                <span>{{ __('security.recovery_copy_all') }}</span>
            </span>
            <span x-show="copied" x-cloak class="gv-recovery-btn-inner">
                <x-filament::icon icon="heroicon-o-check" class="gv-icon-sm" />
                <span>{{ __('security.recovery_copied') }}</span>
            </span>
        </button>
        <a href="{{ $downloadHref }}" download="gavreka-recovery-codes.txt" class="fi-btn fi-color-gray fi-outlined fi-size-sm gv-recovery-btn">
            <x-filament::icon icon="heroicon-o-arrow-down-tray" class="gv-icon-sm" />
            <span>{{ __('security.recovery_download') }}</span>
        </a>
    </div>
</div>
