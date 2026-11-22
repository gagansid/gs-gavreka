{{-- Full-screen media viewer (images and videos). Filled by resources/js/public/media-viewer.js; triggers stay plain links without it. --}}
<dialog class="media-viewer on-dark" id="media-viewer" aria-labelledby="media-viewer-title" data-media-viewer
    data-label-counter="{{ __('site.media_counter') }}" data-label-image="{{ __('site.image_number') }}"
    data-label-zoom-in="{{ __('site.zoom_in') }}" data-label-zoom-out="{{ __('site.zoom_out') }}" data-label-video="{{ __('site.video') }}">
    <div class="viewer-shell">
        <div class="viewer-bar">
            <div class="viewer-heading">
                <span class="viewer-counter" data-viewer-counter aria-hidden="true"></span>
                <h2 class="viewer-title" id="media-viewer-title" data-viewer-title>{{ __('site.gallery') }}</h2>
            </div>
            <div class="viewer-actions">
                <button class="btn-icon is-inverse is-round" type="button" data-viewer-zoom aria-label="{{ __('site.zoom_in') }}" title="{{ __('site.zoom_in') }}"><x-site.icon name="zoom-in" class="zoom-in-icon" /><x-site.icon name="zoom-out" class="zoom-out-icon" /></button>
                <a class="btn-icon is-inverse is-round" href="#" target="_blank" rel="noopener" data-viewer-original aria-label="{{ __('site.open_original') }}" title="{{ __('site.open_original') }}"><x-site.icon name="maximize" /></a>
                <button class="btn-icon is-inverse is-round" type="button" data-viewer-close aria-label="{{ __('site.close') }}" title="{{ __('site.close') }}"><x-site.icon name="close" /></button>
            </div>
        </div>
        <div class="viewer-stage" data-viewer-stage>
            <button class="btn-icon is-inverse is-round viewer-nav" type="button" data-viewer-prev aria-label="{{ __('site.previous_image') }}" title="{{ __('site.previous_image') }}"><x-site.icon name="chevron-left" /></button>
            <div class="viewer-frame" data-viewer-frame>
                <div class="viewer-ambient" data-viewer-ambient></div>
                <div class="viewer-media" data-viewer-media></div>
                <p class="viewer-status" data-viewer-loading>{{ __('site.image_loading') }}</p>
                <div class="viewer-error" data-viewer-error hidden>
                    <x-site.icon name="alert-circle" />
                    <p>{{ __('site.image_error') }}</p>
                    <button class="btn btn-inverse-outline" type="button" data-viewer-retry>{{ __('site.retry') }}</button>
                </div>
            </div>
            <button class="btn-icon is-inverse is-round viewer-nav" type="button" data-viewer-next aria-label="{{ __('site.next_image') }}" title="{{ __('site.next_image') }}"><x-site.icon name="chevron-right" /></button>
        </div>
        <div class="viewer-foot">
            <p class="viewer-caption" data-viewer-caption></p>
            <p class="viewer-hint"><span class="hint-keyboard">{{ __('site.media_hint_keyboard') }}</span><span class="hint-touch">{{ __('site.media_hint_touch') }}</span></p>
            <div class="viewer-thumbs" data-viewer-thumbs aria-label="{{ __('site.gallery') }}"></div>
            <div class="viewer-mobile-nav">
                <button class="btn-icon is-inverse is-round" type="button" data-viewer-prev aria-label="{{ __('site.previous_image') }}"><x-site.icon name="chevron-left" /></button>
                <span class="viewer-counter" data-viewer-counter aria-hidden="true"></span>
                <button class="btn-icon is-inverse is-round" type="button" data-viewer-next aria-label="{{ __('site.next_image') }}"><x-site.icon name="chevron-right" /></button>
            </div>
        </div>
        <p class="sr-only" aria-live="polite" data-viewer-live></p>
    </div>
</dialog>
