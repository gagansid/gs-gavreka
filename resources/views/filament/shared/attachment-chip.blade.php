@php
    $viewUrl = $attachment->urlForPanel($panel, false);
    $downloadUrl = $attachment->urlForPanel($panel, true);
    $isImg = $attachment->isImage();
    $isPdf = $attachment->isPdf();
@endphp

<div class="gv-attachment-chip {{ $attachment->is_internal ? 'gv-attachment-internal' : '' }}">
    @if ($isImg)
        <button
            type="button"
            class="gv-attachment-thumb-btn"
            x-on:click="$dispatch('gv-open-image-viewer', {{ \Illuminate\Support\Js::from([
                'src' => $viewUrl,
                'name' => $attachment->original_name,
                'size' => $attachment->humanSize(),
                'downloadUrl' => $downloadUrl,
            ]) }})"
            aria-label="{{ __('client.preview_image') }}: {{ $attachment->original_name }}"
        >
            <img src="{{ $viewUrl }}" alt="{{ $attachment->original_name }}" class="gv-attachment-thumb" loading="lazy" />
        </button>
    @else
        <div class="gv-attachment-icon-box" aria-hidden="true">
            <x-filament::icon
                :icon="$isPdf ? 'heroicon-o-document-text' : 'heroicon-o-archive-box'"
                class="gv-attachment-type-icon"
            />
        </div>
    @endif

    <div class="gv-attachment-info">
        <strong title="{{ $attachment->original_name }}">{{ $attachment->original_name }}</strong>
        <small>{{ $attachment->humanSize() }} · {{ strtoupper(pathinfo($attachment->path, PATHINFO_EXTENSION)) }}</small>
    </div>

    <div class="gv-attachment-actions">
        @if ($isImg)
            <button
                type="button"
                class="gv-icon-link"
                title="{{ __('admin.view') }}"
                aria-label="{{ __('admin.view') }} {{ $attachment->original_name }}"
                x-on:click="$dispatch('gv-open-image-viewer', {{ \Illuminate\Support\Js::from([
                    'src' => $viewUrl,
                    'name' => $attachment->original_name,
                    'size' => $attachment->humanSize(),
                    'downloadUrl' => $downloadUrl,
                ]) }})"
            >
                <x-filament::icon icon="heroicon-o-eye" class="gv-icon-sm" />
            </button>
        @elseif ($isPdf)
            <a
                href="{{ $viewUrl }}"
                target="_blank"
                rel="noopener noreferrer"
                class="gv-icon-link"
                title="{{ __('admin.view') }}"
                aria-label="{{ __('admin.view') }} {{ $attachment->original_name }}"
            >
                <x-filament::icon icon="heroicon-o-eye" class="gv-icon-sm" />
            </a>
        @endif
        <a
            href="{{ $downloadUrl }}"
            class="gv-icon-link"
            title="{{ __('client.secure_download') }}"
            aria-label="{{ __('client.secure_download') }} {{ $attachment->original_name }}"
        >
            <x-filament::icon icon="heroicon-o-arrow-down-tray" class="gv-icon-sm" />
        </a>
    </div>
</div>
