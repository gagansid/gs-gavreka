// Clear button inside search fields: visible only while the field has text.
export function initSearchClear(doc = document) {
    doc.querySelectorAll('[data-search-field]').forEach((wrapper) => {
        const input = wrapper.querySelector('input');
        const clear = wrapper.querySelector('[data-search-clear]');
        if (!input || !clear) return;
        const sync = () => { clear.hidden = input.value === ''; };
        input.addEventListener('input', sync);
        clear.addEventListener('click', () => {
            input.value = '';
            sync();
            input.focus();
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
    });
}
