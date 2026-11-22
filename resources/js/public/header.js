// Sticky header: shadow once the page scrolls, and compact mode kept accurate after fonts load and on resize.
// The inline script after the header (layout.blade.php) sets compact mode before first paint and exposes gvCompact().
export function initHeader(doc = document, win = window) {
    const header = doc.querySelector('[data-site-header]');
    if (!header) return;

    const sentinel = doc.createElement('div');
    sentinel.setAttribute('aria-hidden', 'true');
    sentinel.style.cssText = 'position:absolute;top:0;left:0;width:1px;height:8px;pointer-events:none';
    doc.body.prepend(sentinel);
    if ('IntersectionObserver' in win) {
        new win.IntersectionObserver(([entry]) => header.classList.toggle('is-scrolled', !entry.isIntersecting)).observe(sentinel);
    }

    const update = () => {
        const before = header.classList.contains('is-compact');
        header.gvCompact?.();
        if (before !== header.classList.contains('is-compact')) header.dispatchEvent(new CustomEvent('gv:compact-change'));
    };
    const bar = header.querySelector('.header-bar');
    if (bar && 'ResizeObserver' in win) new win.ResizeObserver(() => win.requestAnimationFrame(update)).observe(bar);
    doc.fonts?.ready.then(update);
}
