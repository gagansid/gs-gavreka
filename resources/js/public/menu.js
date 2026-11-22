// Compact-mode menu panel: inert while closed, focus moves in on open and back to the toggle on Escape,
// page behind is inert and scroll-locked, and nothing animates on load (transitions start after init).
export function initMenu(doc = document, win = window) {
    const header = doc.querySelector('[data-site-header]');
    const toggle = doc.querySelector('[data-menu-toggle]');
    const panel = doc.getElementById('site-menu');
    if (!header || !toggle || !panel) return;

    const label = toggle.querySelector('[data-menu-label]');
    let open = false;
    const set = (next, { restoreFocus = false } = {}) => {
        open = Boolean(next) && header.classList.contains('is-compact');
        toggle.setAttribute('aria-expanded', String(open));
        if (label) label.textContent = open ? label.dataset.closeLabel : label.dataset.openLabel;
        panel.classList.toggle('is-open', open);
        panel.inert = !open;
        doc.documentElement.classList.toggle('menu-open', open);
        doc.querySelectorAll('main, footer, [data-back-to-top]').forEach((element) => { element.inert = open; });
        if (open) panel.querySelector('a[href], button')?.focus({ preventScroll: true });
        else if (restoreFocus) toggle.focus();
    };

    set(false);
    win.requestAnimationFrame(() => win.requestAnimationFrame(() => doc.documentElement.classList.add('menu-ready')));
    toggle.addEventListener('click', () => set(!open));
    doc.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && open) set(false, { restoreFocus: true });
    });
    doc.addEventListener('click', (event) => {
        if (open && !header.contains(event.target)) set(false);
    });
    panel.addEventListener('click', (event) => {
        if (event.target.closest('a')) set(false);
    });
    header.addEventListener('gv:compact-change', () => {
        if (!header.classList.contains('is-compact')) set(false);
    });
}
