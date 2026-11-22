// Full-screen media viewer for images and videos.
// - Native <dialog> (focus trap, top layer); focus returns to the trigger on close.
// - Media is never cropped; leftover space shows a blurred translucent copy (--viewer-ambient).
// - Transparent images get a light checkerboard instead of the ambient layer.
// - Videos load only when their item becomes active (privacy facade) and are removed on navigate/close.
// - Keyboard: arrows, Home/End, Esc (unzoom first), Z. Touch: swipe, swipe down to close, double tap to zoom.

export function wrapIndex(index, total) {
    return total > 0 ? ((index % total) + total) % total : 0;
}

/** Largest pan offset (px) that keeps a zoomed image covering its frame on one axis. */
export function clampPan(offset, scaledSize, frameSize) {
    const limit = Math.max(0, (scaledSize - frameSize) / 2);
    return Math.min(limit, Math.max(-limit, offset));
}

/** 'next' | 'prev' | 'close' | null for a finished touch gesture. */
export function swipeAction(dx, dy, { swipe = 50, close = 80 } = {}) {
    if (Math.abs(dx) > swipe && Math.abs(dx) > Math.abs(dy)) return dx < 0 ? 'next' : 'prev';
    if (dy > close && dy > Math.abs(dx)) return 'close';
    return null;
}

const cssUrl = (url) => `url("${String(url).replace(/["\\\n\r]/g, encodeURIComponent)}")`;

function collectItems(doc) {
    // Prose images become triggers too (progressive enhancement), in document order with the other media.
    doc.querySelectorAll('[data-media-scope] img').forEach((image) => {
        if (image.closest('[data-media-trigger]')) return;
        const link = doc.createElement('a');
        link.href = image.currentSrc || image.src;
        link.className = 'prose-media';
        link.dataset.mediaTrigger = '';
        link.dataset.mediaType = 'image';
        link.dataset.mediaSrc = link.href;
        link.dataset.mediaTitle = image.alt || '';
        link.setAttribute('aria-haspopup', 'dialog');
        image.replaceWith(link);
        link.append(image);
    });

    return [...doc.querySelectorAll('[data-media-trigger]')].map((trigger) => ({
        trigger,
        type: trigger.dataset.mediaType === 'video' ? 'video' : 'image',
        src: trigger.dataset.mediaSrc || trigger.getAttribute('href'),
        original: trigger.getAttribute('href'),
        poster: trigger.dataset.mediaPoster || '',
        provider: trigger.dataset.mediaProvider || 'file',
        title: trigger.dataset.mediaTitle || trigger.querySelector('img')?.alt || '',
        thumb: trigger.querySelector('img')?.currentSrc || trigger.querySelector('img')?.src || trigger.dataset.mediaPoster || '',
    }));
}

function hasTransparency(image, doc) {
    try {
        const canvas = doc.createElement('canvas');
        canvas.width = 32;
        canvas.height = 32;
        const context = canvas.getContext('2d', { willReadFrequently: true });
        context.drawImage(image, 0, 0, 32, 32);
        const data = context.getImageData(0, 0, 32, 32).data;
        for (let i = 3; i < data.length; i += 4) if (data[i] < 250) return true;
    } catch {
        // Cross-origin or decode issue: treat as opaque.
    }
    return false;
}

export function initMediaViewer(doc = document, win = window) {
    const viewer = doc.querySelector('[data-media-viewer]');
    if (!viewer || typeof viewer.showModal !== 'function') return;
    const items = collectItems(doc);
    if (!items.length) return;

    const $ = (selector) => viewer.querySelector(selector);
    const $$ = (selector) => [...viewer.querySelectorAll(selector)];
    const frame = $('[data-viewer-frame]');
    const media = $('[data-viewer-media]');
    const ambient = $('[data-viewer-ambient]');
    const loading = $('[data-viewer-loading]');
    const failure = $('[data-viewer-error]');
    const title = $('[data-viewer-title]');
    const caption = $('[data-viewer-caption]');
    const live = $('[data-viewer-live]');
    const thumbs = $('[data-viewer-thumbs]');
    const zoomButton = $('[data-viewer-zoom]');
    const original = $('[data-viewer-original]');
    const reduced = win.matchMedia('(prefers-reduced-motion: reduce)');
    const labels = viewer.dataset;
    let index = 0;
    let opener = null;
    let zoom = 1;
    let pan = { x: 0, y: 0 };
    let current = null;

    viewer.classList.toggle('is-single', items.length < 2);
    items.forEach((item, position) => {
        const button = doc.createElement('button');
        button.type = 'button';
        button.className = 'viewer-thumb';
        button.setAttribute('aria-label', item.title || labels.labelImage.replace(':number', position + 1));
        if (item.thumb) {
            const image = doc.createElement('img');
            image.src = item.thumb;
            image.alt = '';
            image.loading = 'lazy';
            button.append(image);
        }
        if (item.type === 'video') button.classList.add('is-video');
        button.addEventListener('click', () => show(position));
        thumbs.append(button);
    });

    const applyTransform = () => {
        if (!current || current.tagName !== 'IMG') return;
        current.style.transform = zoom > 1 ? `translate(${pan.x}px, ${pan.y}px) scale(${zoom})` : '';
        viewer.classList.toggle('is-zoomed', zoom > 1);
        zoomButton.setAttribute('aria-label', zoom > 1 ? labels.labelZoomOut : labels.labelZoomIn);
        zoomButton.title = zoomButton.getAttribute('aria-label');
    };
    const maxZoom = () => (current && current.tagName === 'IMG' && current.naturalWidth ? Math.min(2, Math.max(1, current.naturalWidth / current.clientWidth)) : 1);
    const setZoom = (value) => {
        zoom = value > 1 ? maxZoom() : 1;
        pan = { x: 0, y: 0 };
        applyTransform();
    };
    const panBy = (dx, dy) => {
        if (!current || zoom === 1) return;
        pan.x = clampPan(pan.x + dx, current.clientWidth * zoom, media.clientWidth);
        pan.y = clampPan(pan.y + dy, current.clientHeight * zoom, media.clientHeight);
        applyTransform();
    };

    const ready = () => {
        loading.hidden = true;
        frame.classList.add('is-ready');
        if (current?.tagName === 'IMG') {
            const transparent = hasTransparency(current, doc);
            current.classList.toggle('is-transparent', transparent);
            frame.classList.toggle('is-transparent', transparent);
            zoomButton.disabled = maxZoom() <= 1.05;
        }
    };

    function show(position) {
        index = wrapIndex(position, items.length);
        const item = items[index];
        zoom = 1;
        pan = { x: 0, y: 0 };
        viewer.classList.remove('is-zoomed');
        frame.classList.remove('is-ready', 'is-transparent');
        failure.hidden = true;
        loading.hidden = false;
        media.replaceChildren();
        const total = items.length;
        const heading = item.title || (item.type === 'video' ? labels.labelVideo : labels.labelImage.replace(':number', index + 1));
        title.textContent = heading;
        caption.textContent = item.title;
        $$('[data-viewer-counter]').forEach((counter) => { counter.textContent = `${index + 1} / ${total}`; });
        live.textContent = `${heading} — ${labels.labelCounter.replace(':current', index + 1).replace(':total', total)}`;
        ambient.style.setProperty('--viewer-ambient', item.type === 'video' ? (item.poster ? cssUrl(item.poster) : '') : cssUrl(item.src));
        viewer.classList.toggle('is-video', item.type === 'video');
        original.hidden = item.type === 'video';
        original.href = item.original || item.src;
        zoomButton.hidden = item.type === 'video';
        $$('.viewer-thumb').forEach((thumb, i) => thumb.setAttribute('aria-current', String(i === index)));
        thumbs.children[index]?.scrollIntoView({ block: 'nearest', inline: 'center', behavior: reduced.matches ? 'auto' : 'smooth' });

        if (item.type === 'video') {
            if (item.provider === 'file') {
                current = doc.createElement('video');
                current.controls = true;
                current.playsInline = true;
                current.preload = 'metadata';
                if (item.poster) current.poster = item.poster;
                current.src = item.src;
                current.addEventListener('loadedmetadata', ready, { once: true });
                current.addEventListener('error', () => { loading.hidden = true; failure.hidden = false; }, { once: true });
            } else {
                current = doc.createElement('iframe');
                current.src = item.src;
                current.title = heading;
                current.allow = 'autoplay; fullscreen; picture-in-picture; encrypted-media';
                current.allowFullscreen = true;
                current.referrerPolicy = 'strict-origin-when-cross-origin';
                current.addEventListener('load', ready, { once: true });
            }
            media.append(current);
        } else {
            current = doc.createElement('img');
            current.alt = item.title;
            current.decoding = 'async';
            current.draggable = false;
            current.addEventListener('load', ready, { once: true });
            current.addEventListener('error', () => { loading.hidden = true; failure.hidden = false; current.hidden = true; }, { once: true });
            current.src = item.src;
            media.append(current);
            if (current.complete && current.naturalWidth) ready();
        }
        // Warm up the neighbours so arrows feel instant (images only; never third-party video).
        [index - 1, index + 1].map((i) => items[wrapIndex(i, total)]).filter((next) => next.type === 'image').forEach((next) => { new win.Image().src = next.src; });
    }

    const open = (position, trigger) => {
        opener = trigger;
        show(position);
        viewer.showModal();
        doc.documentElement.classList.add('viewer-open');
        $('[data-viewer-close]').focus({ preventScroll: true });
        win.requestAnimationFrame(() => viewer.classList.add('is-visible'));
    };
    let closing = null;
    const close = () => {
        if (closing) return;
        viewer.classList.remove('is-visible');
        if (reduced.matches) viewer.close();
        else closing = win.setTimeout(() => viewer.close(), 200);
    };

    items.forEach((item, position) => item.trigger.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        open(position, item.trigger);
    }));
    $$('[data-viewer-prev]').forEach((button) => button.addEventListener('click', () => show(index - 1)));
    $$('[data-viewer-next]').forEach((button) => button.addEventListener('click', () => show(index + 1)));
    $('[data-viewer-close]').addEventListener('click', close);
    $('[data-viewer-retry]').addEventListener('click', () => show(index));
    zoomButton.addEventListener('click', () => setZoom(zoom > 1 ? 1 : 2));
    viewer.addEventListener('cancel', (event) => {
        event.preventDefault();
        if (zoom > 1) setZoom(1);
        else close();
    });
    viewer.addEventListener('close', () => {
        win.clearTimeout(closing);
        closing = null;
        media.replaceChildren();
        current = null;
        viewer.classList.remove('is-visible', 'is-zoomed');
        doc.documentElement.classList.remove('viewer-open');
        opener?.focus({ preventScroll: true });
    });
    viewer.addEventListener('keydown', (event) => {
        const keys = { ArrowLeft: () => show(index - 1), ArrowRight: () => show(index + 1), Home: () => show(0), End: () => show(items.length - 1) };
        if (zoom > 1 && event.key.startsWith('Arrow')) return;
        if (keys[event.key]) {
            event.preventDefault();
            keys[event.key]();
        } else if ((event.key === 'z' || event.key === 'Z') && !zoomButton.hidden && !zoomButton.disabled) {
            setZoom(zoom > 1 ? 1 : 2);
        }
    });
    // Clicking the translucent area around the media closes the viewer.
    $('[data-viewer-stage]').addEventListener('click', (event) => {
        if (zoom === 1 && (event.target === frame || event.target === media || event.target.matches('[data-viewer-stage], .viewer-ambient'))) close();
    });
    media.addEventListener('dblclick', () => {
        if (current?.tagName === 'IMG' && !zoomButton.disabled) setZoom(zoom > 1 ? 1 : 2);
    });

    let pointer = null;
    let lastTap = 0;
    media.addEventListener('pointerdown', (event) => {
        if (current?.tagName !== 'IMG') return;
        pointer = { id: event.pointerId, x: event.clientX, y: event.clientY, startX: event.clientX, startY: event.clientY, type: event.pointerType };
        if (zoom > 1) media.setPointerCapture(event.pointerId);
    });
    media.addEventListener('pointermove', (event) => {
        if (!pointer || pointer.id !== event.pointerId) return;
        if (zoom > 1) {
            panBy(event.clientX - pointer.x, event.clientY - pointer.y);
        } else if (pointer.type !== 'mouse') {
            const dy = Math.max(0, event.clientY - pointer.startY);
            frame.style.transform = dy ? `translateY(${dy}px)` : '';
            viewer.style.setProperty('--viewer-drag', String(Math.min(1, dy / 300)));
        }
        pointer.x = event.clientX;
        pointer.y = event.clientY;
    });
    const endPointer = (event) => {
        if (!pointer || pointer.id !== event.pointerId) return;
        const dx = event.clientX - pointer.startX;
        const dy = event.clientY - pointer.startY;
        const type = pointer.type;
        pointer = null;
        frame.style.transform = '';
        viewer.style.removeProperty('--viewer-drag');
        if (zoom > 1 || type === 'mouse') return;
        const action = swipeAction(dx, dy);
        if (action === 'next') show(index + 1);
        else if (action === 'prev') show(index - 1);
        else if (action === 'close') close();
        else if (Math.abs(dx) < 10 && Math.abs(dy) < 10) {
            const now = Date.now();
            if (now - lastTap < 300 && !zoomButton.disabled) setZoom(zoom > 1 ? 1 : 2);
            lastTap = now;
        }
    };
    media.addEventListener('pointerup', endPointer);
    media.addEventListener('pointercancel', endPointer);
}
