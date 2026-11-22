// Short status message in the shared live region (role="status"), removed after three seconds.
export function toast(message, doc = document, win = window) {
    const region = doc.querySelector('[data-toast-region]');
    if (!region || !message) return;
    const item = doc.createElement('div');
    item.className = 'toast';
    item.textContent = message;
    region.append(item);
    win.requestAnimationFrame(() => item.classList.add('is-visible'));
    win.setTimeout(() => {
        item.classList.remove('is-visible');
        win.setTimeout(() => item.remove(), 250);
    }, 3000);
}
