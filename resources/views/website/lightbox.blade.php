<dialog class="image-dialog" aria-labelledby="gallery-title" data-gallery-dialog data-image-label="{{ __('site.image_number') }}">
    <div class="gallery-toolbar">
        <div><p class="gallery-eyebrow">GAVREKA / {{ __('site.gallery') }}</p><h2 id="gallery-title" data-gallery-title>{{ __('site.gallery') }}</h2></div>
        <button class="gallery-control" type="button" data-gallery-close aria-label="{{ __('site.close') }}"><x-site.icon name="close" /></button>
    </div>
    <div class="gallery-stage" aria-busy="false">
        <span class="gallery-loading" data-gallery-loading role="status" hidden>{{ __('site.image_loading') }}</span>
        <img data-gallery-image alt="">
        <p class="gallery-error" data-gallery-error hidden>{{ __('site.image_error') }}</p>
    </div>
    <div class="gallery-navigation">
        <button class="gallery-control" type="button" data-gallery-prev aria-label="{{ __('site.previous_image') }}"><x-site.icon name="arrow-left" /></button>
        <div><p data-gallery-caption aria-live="polite"></p><p class="gallery-hint">{{ __('site.gallery_hint') }}</p></div>
        <button class="gallery-control" type="button" data-gallery-next aria-label="{{ __('site.next_image') }}"><x-site.icon name="arrow-right" /></button>
    </div>
    <div class="gallery-thumbnails" data-gallery-thumbnails aria-label="{{ __('site.gallery') }}"></div>
</dialog>
