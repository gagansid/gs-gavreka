{{-- Theme preview: illustrative only, reads the unsaved colors from the form state. No operational controls. --}}
<figure class="gv-theme-preview" aria-label="{{ __('admin.preview') }}"
    x-data
    x-bind:style="{
        '--preview-primary': $wire.data.primary_color || '#2d4282',
        '--preview-sidebar': $wire.data.sidebar_color || '#2d4282',
        '--preview-accent': $wire.data.accent_color || '#b8c0d4',
    }">
    <figcaption><strong>{{ __('admin.preview') }}</strong><span>{{ __('admin.preview_note') }}</span></figcaption>
    <div class="gv-theme-preview-frame" aria-hidden="true">
        <div class="gv-theme-preview-sidebar">
            <span class="gv-theme-preview-brand">{{ \App\Support\Brand::name() }}<i>.</i></span>
            <span class="gv-theme-preview-item gv-active">{{ __('admin.preview_menu') }}</span>
            <span class="gv-theme-preview-item"></span>
            <span class="gv-theme-preview-item"></span>
        </div>
        <div class="gv-theme-preview-content">
            <span class="gv-theme-preview-line"></span>
            <span class="gv-theme-preview-line gv-short"></span>
            <span class="gv-theme-preview-button">{{ __('admin.preview_button') }}</span>
        </div>
    </div>
</figure>
