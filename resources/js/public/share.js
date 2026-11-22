import { toast } from './toast';

// Copy buttons ([data-copy]) for links and email addresses, with a textarea fallback for older browsers.
export function initCopyButtons(doc = document, win = window) {
    doc.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-copy]');
        if (!button) return;
        const value = button.dataset.copy;
        try {
            await win.navigator.clipboard.writeText(value);
        } catch {
            const field = doc.createElement('textarea');
            field.value = value;
            field.setAttribute('readonly', '');
            field.style.cssText = 'position:fixed;top:0;left:0;opacity:0';
            doc.body.append(field);
            field.select();
            doc.execCommand('copy');
            field.remove();
        }
        toast(button.dataset.copied, doc, win);
    });
}
