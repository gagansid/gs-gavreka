// Floating "back to top" button, visible after 1.5 screens of scrolling. Focus returns to the main landmark.
export function initBackToTop(doc = document, win = window) {
    const button = doc.querySelector('[data-back-to-top]');
    if (!button) return;
    let queued = false;
    const update = () => {
        queued = false;
        button.classList.toggle('is-visible', win.scrollY > win.innerHeight * 1.5);
    };
    win.addEventListener('scroll', () => {
        if (!queued) {
            queued = true;
            win.requestAnimationFrame(update);
        }
    }, { passive: true });
    update();
    button.addEventListener('click', () => {
        const reduce = win.matchMedia('(prefers-reduced-motion: reduce)').matches;
        win.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' });
        doc.getElementById('main')?.focus({ preventScroll: true });
    });
}
