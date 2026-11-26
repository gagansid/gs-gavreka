<div
    x-data="{
        open: false,
        src: '',
        name: '',
        size: '',
        downloadUrl: '',
        show(detail) {
            this.src = detail.src || '';
            this.name = detail.name || '';
            this.size = detail.size || '';
            this.downloadUrl = detail.downloadUrl || this.src;
            this.open = true;
        },
        close() {
            this.open = false;
            this.src = '';
        }
    }"
    x-on:gv-open-image-viewer.window="show($event.detail)"
    x-on:keydown.escape.window="if (open) close()"
>
    <template x-teleport="body">
        <div
            x-show="open"
            x-cloak
            class="gv-img-viewer-backdrop"
            role="dialog"
            aria-modal="true"
            :aria-label="name || '{{ __('client.image_preview') }}'"
            x-on:click.self="close()"
        >
            <div class="gv-img-viewer-dialog">
                <header class="gv-img-viewer-head">
                    <div class="gv-img-viewer-meta">
                        <strong x-text="name"></strong>
                        <small x-show="size" x-text="size"></small>
                    </div>
                    <div class="gv-inline-actions">
                        <a
                            :href="downloadUrl"
                            class="gv-img-viewer-btn"
                            download
                        >
                            <x-filament::icon icon="heroicon-o-arrow-down-tray" class="gv-icon-sm" />
                            <span>{{ __('client.secure_download') }}</span>
                        </a>
                        <button
                            type="button"
                            class="gv-img-viewer-btn gv-img-viewer-close"
                            x-on:click="close()"
                            aria-label="{{ __('admin.close') }}"
                        >
                            <x-filament::icon icon="heroicon-o-x-mark" class="gv-icon-sm" />
                        </button>
                    </div>
                </header>
                <div class="gv-img-viewer-stage">
                    <img :src="src" :alt="name" class="gv-img-viewer-img" />
                </div>
            </div>
        </div>
    </template>
</div>
