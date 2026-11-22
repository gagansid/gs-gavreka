// Broken images inside [data-img-fallback] switch to the brand placeholder instead of a broken icon.
export function initImageFallbacks(doc = document) {
    const mark = (image) => image.parentElement?.classList.add('is-broken');
    doc.querySelectorAll('[data-img-fallback] > img').forEach((image) => {
        if (image.complete && image.naturalWidth === 0 && image.getAttribute('src')) mark(image);
    });
    doc.addEventListener('error', (event) => {
        if (event.target instanceof HTMLImageElement && event.target.parentElement?.matches('[data-img-fallback]')) mark(event.target);
    }, true);
}
